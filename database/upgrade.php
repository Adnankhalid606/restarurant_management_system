<?php
/**
 * Upgrade an existing database. Safe to run more than once.
 * Take a backup first, then run:  C:\xampp\php\php.exe database\upgrade.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('DB_USE_ADMIN', true); // table changes need more rights than the app's own database user
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/order-service.php';

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS login_attempts (
    id int(11) NOT NULL AUTO_INCREMENT,
    login_name varchar(150) NOT NULL,
    ip_address varchar(45) NOT NULL,
    attempted_at datetime NOT NULL,
    PRIMARY KEY (id),
    KEY idx_login_attempts_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS invoice_adjustments (
    id int(11) NOT NULL AUTO_INCREMENT,
    bill_id int(11) NOT NULL,
    type enum('discount','refund','correction','void') NOT NULL,
    amount decimal(10,2) NOT NULL,
    reason varchar(255) NOT NULL,
    created_by int(11) DEFAULT NULL,
    created_at timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (id),
    KEY idx_invoice_adjustments_bill (bill_id),
    KEY idx_invoice_adjustments_user (created_by),
    CONSTRAINT fk_invoice_adjustments_bill FOREIGN KEY (bill_id) REFERENCES bills (id) ON DELETE CASCADE,
    CONSTRAINT fk_invoice_adjustments_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
echo "Tables login_attempts and invoice_adjustments: ready\n";

$column = mysqli_query($conn, "SHOW COLUMNS FROM order_items LIKE 'added_at'");
if (mysqli_num_rows($column) === 0) {
    mysqli_query($conn, "ALTER TABLE order_items ADD COLUMN added_at datetime DEFAULT NULL");
}
echo "Column order_items.added_at: ready\n";

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS audit_log (
    id int(11) NOT NULL AUTO_INCREMENT,
    user_id int(11) DEFAULT NULL,
    user_name varchar(100) NOT NULL,
    action varchar(50) NOT NULL,
    entity varchar(50) NOT NULL,
    entity_id int(11) DEFAULT NULL,
    details varchar(500) NOT NULL DEFAULT '',
    created_at timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (id),
    KEY idx_audit_log_entity (entity, entity_id),
    KEY idx_audit_log_user (user_id),
    CONSTRAINT fk_audit_log_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS purchase_payments (
    id int(11) NOT NULL AUTO_INCREMENT,
    purchase_id int(11) NOT NULL,
    amount decimal(10,2) NOT NULL,
    payment_method_id int(11) DEFAULT NULL,
    payment_date datetime DEFAULT NULL,
    notes varchar(255) DEFAULT NULL,
    created_by int(11) DEFAULT NULL,
    created_at timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (id),
    KEY idx_purchase_payments_purchase (purchase_id),
    KEY idx_purchase_payments_method (payment_method_id),
    KEY idx_purchase_payments_user (created_by),
    KEY idx_purchase_payments_date (payment_date),
    CONSTRAINT fk_purchase_payments_purchase FOREIGN KEY (purchase_id) REFERENCES purchases (id),
    CONSTRAINT fk_purchase_payments_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods (id) ON DELETE SET NULL,
    CONSTRAINT fk_purchase_payments_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS purchase_returns (
    id int(11) NOT NULL AUTO_INCREMENT,
    purchase_id int(11) NOT NULL,
    purchase_item_id int(11) NOT NULL,
    quantity decimal(10,3) NOT NULL,
    amount decimal(10,2) NOT NULL,
    reason varchar(255) NOT NULL,
    created_by int(11) DEFAULT NULL,
    created_at timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (id),
    KEY idx_purchase_returns_purchase (purchase_id),
    KEY idx_purchase_returns_item (purchase_item_id),
    KEY idx_purchase_returns_user (created_by),
    CONSTRAINT fk_purchase_returns_purchase FOREIGN KEY (purchase_id) REFERENCES purchases (id),
    CONSTRAINT fk_purchase_returns_item FOREIGN KEY (purchase_item_id) REFERENCES purchase_items (id),
    CONSTRAINT fk_purchase_returns_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

echo "Tables audit_log, purchase_payments and purchase_returns: ready\n";

// The part of a refund or write-off that lowers sales (without its tax), so reports can count it on its own day
$column = mysqli_query($conn, "SHOW COLUMNS FROM invoice_adjustments LIKE 'net_amount'");
if (mysqli_num_rows($column) === 0) {
    mysqli_query($conn, "ALTER TABLE invoice_adjustments ADD COLUMN net_amount decimal(10,2) NOT NULL DEFAULT 0.00 AFTER amount");
    mysqli_query($conn, "UPDATE invoice_adjustments JOIN bills ON bills.id = invoice_adjustments.bill_id
        SET invoice_adjustments.net_amount = ROUND(invoice_adjustments.amount
            * IF(bills.total_amount > 0, 1 - bills.tax / bills.total_amount, 1), 2)
        WHERE invoice_adjustments.type IN ('refund', 'void')");
}
echo "Column invoice_adjustments.net_amount: ready\n";

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS app_settings (
    name varchar(50) NOT NULL,
    value varchar(255) NOT NULL,
    updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
// Start with the tax rate used on most invoices so far; an admin can change it under Tax Settings
mysqli_query($conn, "INSERT IGNORE INTO app_settings (name, value)
    SELECT 'tax_rate', COALESCE((SELECT tax_input FROM bills WHERE tax_type = 'percentage'
        GROUP BY tax_input ORDER BY COUNT(*) DESC, tax_input LIMIT 1), 0)");
$rate = mysqli_fetch_assoc(mysqli_query($conn, "SELECT value FROM app_settings WHERE name = 'tax_rate'"))['value'];
echo "Tax rate for new invoices: $rate%\n";

// Cash counter shifts; open_slot is 1 while a shift is open, so each cash drawer can have only one open shift
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS cash_shifts (
    id int(11) NOT NULL AUTO_INCREMENT,
    payment_method_id int(11) NOT NULL,
    open_slot tinyint(1) DEFAULT 1,
    opened_by int(11) NOT NULL,
    opened_at datetime NOT NULL,
    opening_cash decimal(10,2) NOT NULL,
    opening_note varchar(255) NOT NULL DEFAULT '',
    closed_by int(11) DEFAULT NULL,
    closed_at datetime DEFAULT NULL,
    expected_cash decimal(12,2) DEFAULT NULL,
    counted_cash decimal(10,2) DEFAULT NULL,
    cash_left decimal(10,2) DEFAULT NULL,
    closing_note varchar(255) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    UNIQUE KEY uq_cash_shifts_open (open_slot, payment_method_id),
    KEY idx_cash_shifts_method (payment_method_id),
    KEY idx_cash_shifts_opened_by (opened_by),
    KEY idx_cash_shifts_closed_by (closed_by),
    CONSTRAINT fk_cash_shifts_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods (id),
    CONSTRAINT fk_cash_shifts_opened_by FOREIGN KEY (opened_by) REFERENCES users (id),
    CONSTRAINT fk_cash_shifts_closed_by FOREIGN KEY (closed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS cash_movements (
    id int(11) NOT NULL AUTO_INCREMENT,
    shift_id int(11) NOT NULL,
    type enum('sale','refund','supplier','expense','salary','cash_in','cash_out') NOT NULL,
    amount decimal(10,2) NOT NULL,
    reference_id int(11) DEFAULT NULL,
    note varchar(255) NOT NULL DEFAULT '',
    created_by int(11) DEFAULT NULL,
    created_at timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (id),
    KEY idx_cash_movements_shift (shift_id),
    KEY idx_cash_movements_reference (type, reference_id),
    KEY idx_cash_movements_user (created_by),
    CONSTRAINT fk_cash_movements_shift FOREIGN KEY (shift_id) REFERENCES cash_shifts (id),
    CONSTRAINT fk_cash_movements_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

// Shifts from before separate drawers belong to the cash method their payments used, else to the first cash method
$column = mysqli_query($conn, "SHOW COLUMNS FROM cash_shifts LIKE 'payment_method_id'");
if (mysqli_num_rows($column) === 0) {
    mysqli_query($conn, "ALTER TABLE cash_shifts ADD COLUMN payment_method_id int(11) DEFAULT NULL AFTER id");
}
mysqli_query($conn, "UPDATE cash_shifts SET payment_method_id = COALESCE(
        (SELECT invoice_payments.payment_method_id FROM cash_movements
         JOIN invoice_payments ON invoice_payments.bill_id = cash_movements.reference_id
             AND invoice_payments.amount = cash_movements.amount AND invoice_payments.classification = 'Cash'
         WHERE cash_movements.shift_id = cash_shifts.id AND cash_movements.type = 'sale' AND invoice_payments.payment_method_id IS NOT NULL
         GROUP BY invoice_payments.payment_method_id ORDER BY COUNT(*) DESC, invoice_payments.payment_method_id LIMIT 1),
        (SELECT id FROM payment_methods ORDER BY classification = 'Cash' DESC, id LIMIT 1))
    WHERE payment_method_id IS NULL");
if (mysqli_num_rows(mysqli_query($conn, "SHOW INDEX FROM cash_shifts WHERE Key_name = 'idx_cash_shifts_method'")) === 0) {
    mysqli_query($conn, "ALTER TABLE cash_shifts
        MODIFY payment_method_id int(11) NOT NULL,
        DROP INDEX uq_cash_shifts_open,
        ADD UNIQUE KEY uq_cash_shifts_open (open_slot, payment_method_id),
        ADD KEY idx_cash_shifts_method (payment_method_id),
        ADD CONSTRAINT fk_cash_shifts_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods (id)");
}
echo "Tables cash_shifts and cash_movements: ready\n";

// The moment an order was completed; older orders take it from their stock deduction
$column = mysqli_query($conn, "SHOW COLUMNS FROM orders LIKE 'completed_at'");
if (mysqli_num_rows($column) === 0) {
    mysqli_query($conn, "ALTER TABLE orders ADD COLUMN completed_at datetime DEFAULT NULL");
}
mysqli_query($conn, "UPDATE orders SET completed_at = COALESCE(
        (SELECT MIN(created_at) FROM inventory_transactions
         WHERE type = 'consumption' AND reference_type = 'order' AND reference_id = orders.id),
        created_at)
    WHERE status = 'completed' AND completed_at IS NULL");
echo "Completion time added to " . mysqli_affected_rows($conn) . " older orders\n";

// Purchases that were already paid get one payment over the full amount
mysqli_query($conn, "INSERT INTO purchase_payments (purchase_id, amount, payment_date, notes)
    SELECT id, total_amount, paid_at, 'Paid in full (recorded before part payments existed)' FROM purchases
    WHERE payment_status = 'paid' AND total_amount > 0
    AND NOT EXISTS (SELECT 1 FROM purchase_payments WHERE purchase_id = purchases.id)");
echo "Payments added for " . mysqli_affected_rows($conn) . " older purchases\n";

// Ingredient cost per dish, so later recipe or price changes do not alter the profit of past sales
$column = mysqli_query($conn, "SHOW COLUMNS FROM order_items LIKE 'ingredient_cost'");
if (mysqli_num_rows($column) === 0) {
    mysqli_query($conn, "ALTER TABLE order_items ADD COLUMN ingredient_cost decimal(12,2) DEFAULT NULL");
}
$orders = mysqli_fetch_all(mysqli_query($conn, "SELECT DISTINCT orders.id FROM orders
    JOIN order_items ON order_items.order_id = orders.id
    WHERE orders.status = 'completed' AND order_items.ingredient_cost IS NULL"), MYSQLI_ASSOC);
mysqli_begin_transaction($conn);
foreach ($orders as $order) {
    save_dish_costs($conn, (int) $order['id']);
}
mysqli_commit($conn);
echo "Dish costs added to " . count($orders) . " older orders\n";

$indexes = [
    ['orders', 'idx_orders_status_created', 'status, created_at'],
    ['orders', 'idx_orders_completed_at', 'completed_at'],
    ['inventory_transactions', 'idx_inventory_type_created', 'type, created_at'],
    ['inventory_transactions', 'idx_inventory_reference', 'reference_type, reference_id'],
];
foreach ($indexes as [$table, $index, $columns]) {
    if (mysqli_num_rows(mysqli_query($conn, "SHOW INDEX FROM $table WHERE Key_name = '$index'")) === 0) {
        mysqli_query($conn, "ALTER TABLE $table ADD KEY $index ($columns)");
    }
}
echo "Report indexes: ready\n";

// Replace passwords stored as plain text with secure hashes; the passwords themselves stay the same
$users = mysqli_fetch_all(mysqli_query($conn, "SELECT id, password FROM users"), MYSQLI_ASSOC);
$stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
$hashed = 0;
mysqli_begin_transaction($conn);
foreach ($users as $user) {
    if (password_get_info($user['password'])['algo'] === null) {
        $hash = password_hash($user['password'], PASSWORD_DEFAULT);
        mysqli_stmt_bind_param($stmt, "si", $hash, $user['id']);
        mysqli_stmt_execute($stmt);
        $hashed++;
    }
}
mysqli_commit($conn);
echo "Passwords secured: $hashed\n";
