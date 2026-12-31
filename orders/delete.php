<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/order-service.php";

requireRole(["admin"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    echo "Method Not Allowed. Deletion requires a POST request.";
    exit;
}

if (!verify_csrf_token()) {
    csrf_failure_response();
}

$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

// Start atomic transaction
mysqli_begin_transaction($conn);

try {
    // 1. Lock and fetch order details with table and financial status
    $sql = "SELECT id, table_id, status, payment_status, total_amount
            FROM orders
            WHERE id = ?
            FOR UPDATE";

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $order = mysqli_fetch_assoc($result);

    if (!$order) {
        throw new Exception("Record not found or invalid identifier.");
    }

    // 2. Financial History Safeguard: Check if any bill/invoice exists for this order
    $check_bill_sql = "SELECT id, invoice_number, payment_status, total_amount FROM bills WHERE order_id = ? LIMIT 1 FOR UPDATE";
    $check_bill_stmt = mysqli_prepare($conn, $check_bill_sql);
    mysqli_stmt_bind_param($check_bill_stmt, "i", $id);
    mysqli_stmt_execute($check_bill_stmt);
    $bill_res = mysqli_stmt_get_result($check_bill_stmt);
    $linked_bill = mysqli_fetch_assoc($bill_res);

    if ($linked_bill) {
        $inv_label = !empty($linked_bill["invoice_number"]) ? $linked_bill["invoice_number"] : "Invoice #" . $linked_bill["id"];
        if ($linked_bill["payment_status"] === "paid" || $order["payment_status"] === "paid") {
            throw new Exception("Cannot delete Order #$id: A paid invoice ($inv_label) exists. Financial audit records cannot be deleted.");
        }
        throw new Exception("Cannot delete Order #$id: An existing invoice ($inv_label) is linked to this order. Please cancel or delete the invoice first.");
    }

    // Direct check on order payment status
    if ($order["payment_status"] === "paid") {
        throw new Exception("Cannot delete Order #$id: This order has already been recorded as paid.");
    }

    // 3. Operational & Inventory Safeguards
    // Once the kitchen has started, the order must be cancelled so its ingredients are recorded as wastage
    if (in_array($order["status"], ["preparing", "ready"], true)) {
        throw new Exception("Cannot delete Order #$id: the kitchen has already started it. Please cancel it instead, so the used ingredients are recorded.");
    }
    if ($order["status"] === "completed") {
        throw new Exception("Cannot delete Order #$id: This order has completed kitchen fulfillment and inventory stock reductions have already been recorded.");
    }
    $reason = posted_reason();
    if ($reason === "") {
        throw new Exception("Please enter a reason for deleting this order.");
    }

    // Direct check for associated inventory transactions
    $check_inv_sql = "SELECT id FROM inventory_transactions WHERE reference_type = 'order' AND reference_id = ? LIMIT 1";
    $check_inv_stmt = mysqli_prepare($conn, $check_inv_sql);
    mysqli_stmt_bind_param($check_inv_stmt, "i", $id);
    mysqli_stmt_execute($check_inv_stmt);
    $inv_res = mysqli_stmt_get_result($check_inv_stmt);
    if (mysqli_num_rows($inv_res) > 0) {
        throw new Exception("Cannot delete Order #$id: Associated inventory deduction records exist. Hard deletion is forbidden to preserve stock accounting.");
    }

    // 4. Release table if no other order is using it
    release_order_table($conn, $id);

    // 5. Delete order line items
    $sql = "DELETE FROM order_items WHERE order_id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    // 6. Delete order record
    $sql = "DELETE FROM orders WHERE id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);

    log_activity($conn, "deleted", "order", $id, "Was {$order["status"]}, total Rs. " . number_format((float) $order["total_amount"], 2) . ". Reason: $reason");

    mysqli_commit($conn);

    $_SESSION["flash_success"] = "Order #$id was successfully deleted.";
    header("Location: index.php");
    exit;

} catch (Exception $error) {
    mysqli_rollback($conn);
    $_SESSION["error"] = $error->getMessage();
    header("Location: index.php");
    exit;
}
