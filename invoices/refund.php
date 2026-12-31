<?php
/**
 * Admin-only money corrections on an invoice:
 * - refund:     money goes back to the customer and the invoice total drops by the same amount
 * - correction: a payment was entered by mistake, so it is reversed and becomes due again
 * - void:       the unpaid balance will never be collected and is written off
 */

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/order-service.php";
require_once "../includes/shift-service.php";

requireRole(["admin"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    echo "Method Not Allowed.";
    exit;
}

if (!verify_csrf_token()) {
    csrf_failure_response();
}
stop_duplicate_submit();

$id = (int) ($_POST["id"] ?? 0);
$type = trim((string) ($_POST["type"] ?? ""));
$amount_raw = trim((string) ($_POST["amount"] ?? ""));
$method_id = (int) ($_POST["payment_method_id"] ?? 0);
$reason = mb_substr(trim((string) ($_POST["reason"] ?? "")), 0, 255);
$acting_user_id = (int) $_SESSION["user_id"];

mysqli_begin_transaction($conn);
try {
    if (!in_array($type, ["refund", "correction", "void"], true)) {
        throw new Exception("Please choose what you want to do.");
    }
    if (mb_strlen($reason) < 3) {
        throw new Exception("Please enter a reason.");
    }

    $stmt = mysqli_prepare($conn, "SELECT * FROM bills WHERE id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $bill = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$bill) {
        throw new Exception("Invoice not found or invalid identifier.");
    }

    $total = round((float) $bill["total_amount"], 2);
    $net_paid = get_bill_net_paid($conn, $id);
    $net_amount = 0.0;

    if ($type === "void") {
        $amount = round($total - $net_paid, 2);
        if ($bill["payment_status"] === "paid" || $amount <= 0) {
            throw new Exception("There is no unpaid balance to write off on this invoice.");
        }
        $net_amount = reduce_bill_total($conn, $bill, $net_paid);
        $done = "Unpaid balance of Rs. " . number_format($amount, 2) . " was written off.";
    } else {
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount_raw) || (float) $amount_raw <= 0) {
            throw new Exception("Please enter a valid amount greater than zero.");
        }
        $amount = round((float) $amount_raw, 2);
        if ($amount > $net_paid) {
            throw new Exception("The amount cannot be more than the Rs. " . number_format($net_paid, 2) . " received on this invoice.");
        }

        $stmt = mysqli_prepare($conn, "SELECT name, classification FROM payment_methods WHERE id = ? AND status = 'active'");
        mysqli_stmt_bind_param($stmt, "i", $method_id);
        mysqli_stmt_execute($stmt);
        $method = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$method) {
            throw new Exception("Please select a valid payment method.");
        }

        $negative_amount = -$amount;
        $note = mb_substr(($type === "refund" ? "Refund: " : "Payment correction: ") . $reason, 0, 255);
        $stmt = mysqli_prepare($conn, "INSERT INTO invoice_payments
            (bill_id, payment_method_id, payment_method_name, classification, amount, payment_date, notes, created_by)
            VALUES (?, ?, ?, ?, ?, NOW(), ?, ?)");
        mysqli_stmt_bind_param($stmt, "iissdsi", $id, $method_id, $method["name"], $method["classification"], $negative_amount, $note, $acting_user_id);
        mysqli_stmt_execute($stmt);

        if ($type === "refund") {
            $net_amount = reduce_bill_total($conn, $bill, $total - $amount);
            $done = "Rs. " . number_format($amount, 2) . " was refunded to the customer.";
        } else {
            $done = "Payment of Rs. " . number_format($amount, 2) . " was reversed and is due again.";
        }

        if ($method["classification"] === "Cash") {
            if ($type === "refund") {
                record_cash_movement($conn, $method_id, "refund", -$amount, $id, $note);
            } elseif (($counted = reverse_cash_payment($conn, $method_id, $id, $amount, $note)) < $amount) {
                $done .= " Rs. " . number_format($amount - $counted, 2) . " of it was not entered in an open shift of " . $method["name"] . ", so that drawer does not change for that part.";
            }
        }
    }

    log_bill_adjustment($conn, $id, $type, $amount, $reason, $net_amount);
    log_activity($conn, $type, "invoice", $id, "Rs. " . number_format($amount, 2) . ". Reason: $reason");
    sync_bill_payment_status($conn, $id, (int) $bill["order_id"]);

    mysqli_commit($conn);
    $_SESSION["flash_success"] = $done;
    finish_form("view.php?id=" . $id);
} catch (Exception $e) {
    mysqli_rollback($conn);
    if ($e instanceof mysqli_sql_exception) {
        throw $e;
    }
    $_SESSION["error"] = $e->getMessage();
}

header("Location: " . ($id > 0 ? "view.php?id=" . $id : "index.php"));
exit;
