<?php
/**
 * Invoices are created automatically when an order becomes ready or completed.
 * This page creates one again when it is missing, for example after an unpaid invoice was deleted.
 */

require_once "../config/database.php";
require_once "../includes/role.php";

requireRole(["admin", "waiter"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    $_SESSION["error"] = "Invoices are created automatically. If one is missing, open the order and choose Generate Invoice.";
    header("Location: index.php");
    exit;
}

if (!verify_csrf_token()) {
    csrf_failure_response();
}

$order_id = (int) ($_POST["order_id"] ?? 0);

mysqli_begin_transaction($conn);
try {
    $stmt = mysqli_prepare($conn, "SELECT id, waiter_id, status FROM orders WHERE id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
    $order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$order) {
        throw new Exception("Record not found or invalid identifier.");
    }
    if ($_SESSION["role"] === "waiter" && (int) $order["waiter_id"] !== (int) $_SESSION["user_id"]) {
        throw new Exception("Access denied to requested order.");
    }

    $invoice = ensureOrderInvoice($conn, $order_id);
    if (!$invoice) {
        throw new Exception("An invoice can only be created for a ready or completed order.");
    }

    mysqli_commit($conn);
    $_SESSION["flash_success"] = "Invoice " . $invoice["invoice_number"] . " is ready for payment.";
    header("Location: view.php?id=" . (int) $invoice["id"]);
    exit;
} catch (Exception $e) {
    mysqli_rollback($conn);
    if ($e instanceof mysqli_sql_exception) {
        throw $e;
    }
    $_SESSION["error"] = $e->getMessage();
    header("Location: ../orders/index.php");
    exit;
}
