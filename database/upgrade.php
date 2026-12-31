<?php
/**
 * Upgrade an existing database. Safe to run more than once.
 * Take a backup first, then run:  C:\xampp\php\php.exe database\upgrade.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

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
