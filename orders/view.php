<?php

require_once "../config/database.php";
require_once "../includes/role.php";

requireRole(["admin", "waiter"]);



// Get Order ID

$id = (int) ($_GET["id"] ?? 0);

if ($id <= 0) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}



// Get Order

$sql = "SELECT
            orders.id,
            orders.waiter_id,
            customers.name AS customer_name,
            customers.phone AS customer_phone,
            restaurant_tables.table_number,
            users.name AS waiter_name,
            orders.order_type,
            orders.status,
            orders.payment_status,
            orders.total_amount,
            orders.created_at

        FROM orders

        LEFT JOIN customers
            ON orders.customer_id = customers.id

        LEFT JOIN restaurant_tables
            ON orders.table_id = restaurant_tables.id

        LEFT JOIN users
            ON orders.waiter_id = users.id

        WHERE orders.id = ?";


$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$order = mysqli_fetch_assoc($result);


if (!$order) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}



//  Check Order Ownership


if ($_SESSION["role"] === "waiter") {

    if ((int) $order["waiter_id"] !== (int) $_SESSION["user_id"]) {
        $_SESSION["error"] = "Access denied to requested order.";
        header("Location: index.php");
        exit;
    }
}



// Get Order Items


$sql = "SELECT
            order_items.quantity,
            order_items.unit_price,
            order_items.subtotal,
            order_items.added_at,
            menu_items.name AS menu_item_name

        FROM order_items

        JOIN menu_items
            ON order_items.menu_item_id = menu_items.id

        WHERE order_items.order_id = ?";


$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id
);

mysqli_stmt_execute($stmt);

$items = mysqli_stmt_get_result($stmt);
$order_items_list = [];
while ($item_row = mysqli_fetch_assoc($items)) {
    $order_items_list[] = $item_row;
}

// Check if order has a linked invoice and actual recorded payments (read-only)
$linked_bill = null;
$linked_payments = [];
$linked_paid_total = 0.0;
$bill_stmt = mysqli_prepare($conn, "SELECT id, invoice_number, subtotal, discount, tax_type, tax_input, tax, total_amount, payment_status FROM bills WHERE order_id = ? LIMIT 1");
if ($bill_stmt) {
    mysqli_stmt_bind_param($bill_stmt, "i", $id);
    mysqli_stmt_execute($bill_stmt);
    $linked_bill = mysqli_fetch_assoc(mysqli_stmt_get_result($bill_stmt));
    mysqli_stmt_close($bill_stmt);
}
if ($linked_bill) {
    $pay_stmt = mysqli_prepare($conn, "SELECT payment_date, payment_method_name, amount, transaction_ref FROM invoice_payments WHERE bill_id = ? ORDER BY payment_date ASC, id ASC");
    if ($pay_stmt) {
        mysqli_stmt_bind_param($pay_stmt, "i", $linked_bill['id']);
        mysqli_stmt_execute($pay_stmt);
        $pay_res = mysqli_stmt_get_result($pay_stmt);
        while ($pr = mysqli_fetch_assoc($pay_res)) {
            $linked_payments[] = $pr;
            $linked_paid_total += (float)$pr['amount'];
        }
        mysqli_stmt_close($pay_stmt);
    }
}
$linked_paid_total = round($linked_paid_total, 2);

$page_title = "Order #" . $id;
$active_menu = "orders";

require_once "../includes/header.php";

$status_class = match($order["status"]) {
    'completed' => 'badge-status-completed',
    'preparing' => 'badge-status-preparing',
    'ready' => 'badge-status-ready',
    'cancelled' => 'badge-status-cancelled',
    default => 'badge-status-pending',
};

$pay_class = match($order["payment_status"]) {
    'paid' => 'badge-status-paid',
    'partial' => 'badge-status-partial',
    default => 'badge-status-unpaid',
};

?>

<!-- Page Header Bar -->
<div class="page-header-bar d-print-none">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
            <h2 class="page-header-title">Order #<?php echo $id; ?></h2>
            <span class="badge-subtle <?php echo $status_class; ?> text-capitalize">
                <?php echo htmlspecialchars($order["status"], ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <span class="badge-subtle <?php echo $pay_class; ?> text-capitalize">
                <?php echo htmlspecialchars($order["payment_status"], ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>
        <p class="page-header-subtitle">
            Placed on <?php echo formatDateTime($order["created_at"]); ?>
        </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Orders</span>
        </a>
        <?php if (in_array($order["status"], ["pending", "preparing", "ready"], true) && $order["payment_status"] !== "paid" && $linked_paid_total <= 0) { ?>
            <a href="add-items.php?id=<?php echo $id; ?>" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-plus-lg"></i>
                <span>Add Items</span>
            </a>
        <?php } ?>
        <?php if (!$linked_bill && in_array($order["status"], ["ready", "completed"], true)) { ?>
            <form method="POST" action="../invoices/create.php" class="d-inline m-0 p-0">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="order_id" value="<?php echo $id; ?>">
                <button type="submit" class="btn btn-success btn-sm d-inline-flex align-items-center gap-1">
                    <i class="bi bi-receipt"></i>
                    <span>Generate Invoice</span>
                </button>
            </form>
        <?php } ?>
        <a href="edit.php?id=<?php echo $id; ?>" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-pencil"></i>
            <span>Edit Order</span>
        </a>
        <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-printer"></i>
            <span>Print Ticket</span>
        </button>
        <button type="button" onclick="triggerThermalPrint()" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-printer"></i>
            <span>Thermal Print</span>
        </button>
    </div>
</div>

<div class="d-print-none">
    <?php require "../includes/flash-messages.php"; ?>
</div>

<div class="row g-4 d-print-none">
    <!-- Left: Order Items Ticket -->
    <div class="col-12 col-lg-8">
        <div class="pos-card mb-4">
            <div class="pos-card-header">
                <span class="pos-card-title"><i class="bi bi-receipt me-2 text-primary"></i>Ordered Items</span>
            </div>
            <div class="pos-card-body p-0">
                <div class="table-responsive">
                    <table class="table table-pos table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th class="text-center" style="width: 100px;">Qty</th>
                                <th class="text-end" style="width: 140px;">Unit Price</th>
                                <th class="text-end" style="width: 140px;">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($order_items_list as $item) { ?>
                                <tr>
                                    <td>
                                        <div class="fw-medium text-dark">
                                            <?php echo htmlspecialchars($item["menu_item_name"], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php if (!empty($item["added_at"])) { ?>
                                                <span class="badge bg-info-subtle text-primary border border-info-subtle ms-1">Added <?php echo date("h:i A", strtotime($item["added_at"])); ?></span>
                                            <?php } ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-light text-dark border px-2 py-1">
                                            <?php echo htmlspecialchars($item["quantity"], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="text-end text-muted">
                                        Rs. <?php echo number_format($item["unit_price"], 2); ?>
                                    </td>
                                    <td class="text-end fw-semibold text-dark">
                                        Rs. <?php echo number_format($item["subtotal"], 2); ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>

                <!-- Order Ticket Totals Footer -->
                <div class="p-3 border-top bg-light">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark fs-6">Total Amount:</span>
                        <span class="fs-4 fw-bold text-primary">Rs. <?php echo number_format($order["total_amount"], 2); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right: Service & Seating Metadata -->
    <div class="col-12 col-lg-4">
        <div class="pos-card">
            <div class="pos-card-header">
                <span class="pos-card-title"><i class="bi bi-info-circle me-2 text-primary"></i>Order Overview</span>
            </div>
            <div class="pos-card-body">
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small">Customer:</span>
                    <span class="fw-medium text-dark">
                        <?php echo htmlspecialchars($order["customer_name"] ?? "Walk-in", ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small">Service Type:</span>
                    <?php if ($order["order_type"] === "dine_in") { ?>
                        <span class="badge bg-light text-dark border"><i class="bi bi-grid-3x3-gap text-muted me-1"></i>Dine In</span>
                    <?php } elseif ($order["order_type"] === "pickup") { ?>
                        <span class="badge bg-light text-muted border"><i class="bi bi-bag me-1"></i>Pickup</span>
                    <?php } elseif ($order["order_type"] === "delivery") { ?>
                        <span class="badge bg-light text-muted border"><i class="bi bi-truck me-1"></i>Delivery</span>
                    <?php } else { ?>
                        <span class="badge bg-light text-muted border text-capitalize"><?php echo htmlspecialchars($order["order_type"], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php } ?>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small">Dining Table:</span>
                    <span class="fw-medium text-dark">
                        <?php echo !empty($order["table_number"]) ? "Table " . htmlspecialchars($order["table_number"], ENT_QUOTES, 'UTF-8') : "<span class=\"text-muted\">N/A</span>"; ?>
                    </span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small">Assigned Waiter:</span>
                    <span class="text-dark">
                        <?php echo htmlspecialchars($order["waiter_name"] ?? "-", ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small">Order Status:</span>
                    <span class="badge-subtle <?php echo $status_class; ?> text-capitalize">
                        <?php echo htmlspecialchars($order["status"], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                    <span class="text-muted small">Payment Status:</span>
                    <span class="badge-subtle <?php echo $pay_class; ?> text-capitalize">
                        <?php echo htmlspecialchars($order["payment_status"], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2">
                    <span class="text-muted small">Placed Date:</span>
                    <span class="text-dark small fw-medium">
                        <?php echo formatDateTime($order["created_at"]); ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php

$thermal_items = [];
$computed_items_subtotal = 0.0;
foreach ($order_items_list as $it) {
    $thermal_items[] = [
        'name' => $it['menu_item_name'],
        'quantity' => $it['quantity'],
        'unit_price' => $it['unit_price'],
        'subtotal' => $it['subtotal']
    ];
    $computed_items_subtotal += (float)$it['subtotal'];
}
$computed_items_subtotal = round($computed_items_subtotal > 0 ? $computed_items_subtotal : (float)$order['total_amount'], 2);

$has_linked_invoice = !empty($linked_bill);
$ord_grand_total = $has_linked_invoice ? round((float)$linked_bill['total_amount'], 2) : round((float)$order['total_amount'], 2);
$ord_balance_due = $has_linked_invoice ? round(max(0, $ord_grand_total - $linked_paid_total), 2) : 0.0;
$ord_pay_status_label = '';
if ($has_linked_invoice) {
    $is_paid_inv = ($linked_bill['payment_status'] === 'paid' || $ord_balance_due <= 0);
    $ord_pay_status_label = $is_paid_inv ? 'Paid in Full' : ($linked_paid_total > 0 ? 'Partially Paid' : 'Unpaid');
}
$ord_tax_label = 'Tax / Surcharge';
if ($has_linked_invoice && ((float)$linked_bill['tax'] > 0 || (float)$linked_bill['tax_input'] > 0)) {
    $ord_tax_label .= (($linked_bill['tax_type'] ?? '') === 'percentage' && isset($linked_bill['tax_input']))
        ? ' (' . rtrim(rtrim(number_format((float)$linked_bill['tax_input'], 2), '0'), '.') . '%)'
        : ' (Fixed)';
}

$thermal_receipt = [
    'mode' => 'order',
    'title' => 'Order Receipt',
    'doc_number' => '#ORD-' . (int)$id,
    'doc_date' => formatDateTime($order['created_at']),
    'order_ref' => '#ORD-' . (int)$id,
    'customer_name' => $order['customer_name'] ?? 'Walk-in Guest',
    'customer_phone' => $order['customer_phone'] ?? '',
    'order_type' => ucwords(str_replace('_', ' ', $order['order_type'])),
    'table_number' => $order['table_number'] ?? '',
    'waiter_name' => $order['waiter_name'] ?? '',
    'order_status' => $order['status'],
    'payment_status_label' => $ord_pay_status_label,
    'items' => $thermal_items,
    'subtotal' => $has_linked_invoice ? round((float)$linked_bill['subtotal'], 2) : $computed_items_subtotal,
    'discount' => $has_linked_invoice ? round((float)$linked_bill['discount'], 2) : 0.0,
    'tax' => $has_linked_invoice ? round((float)$linked_bill['tax'], 2) : 0.0,
    'tax_label' => $ord_tax_label,
    'grand_total' => $ord_grand_total,
    'show_payments' => $has_linked_invoice,
    'total_paid' => $linked_paid_total,
    'balance_due' => $ord_balance_due,
    'payments' => $linked_payments
];
require_once "../includes/thermal-receipt.php";

require_once "../includes/footer.php";

?>