<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/order-service.php";
require_once "../includes/shift-service.php";

requireRole(["admin", "waiter"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    echo "Method Not Allowed. Payment settlement requires a POST request.";
    exit;
}

if (!verify_csrf_token()) {
    csrf_failure_response();
}
stop_duplicate_submit();

$id = (int) ($_POST["id"] ?? 0);
$method_id = (int) ($_POST["payment_method_id"] ?? 0);
$amount_raw = trim($_POST["amount"] ?? "0");
$transaction_ref = trim($_POST["transaction_ref"] ?? "");
$notes = trim($_POST["notes"] ?? "");
$return_to = trim($_POST["return_to"] ?? "");
$acting_user_id = (int) ($_SESSION["user_id"] ?? 0);

if ($return_to === "view" && $id > 0) {
    $redirect_target = "view.php?id=" . $id;
} elseif ($return_to === "orders") {
    $redirect_target = "../orders/index.php";
} else {
    $redirect_target = "index.php";
}

if ($id <= 0) {
    $_SESSION["error"] = "Invalid invoice identifier.";
    header("Location: " . ($return_to === "orders" ? "../orders/index.php" : "index.php"));
    exit;
}

if (!is_numeric($amount_raw) || !is_finite((float) $amount_raw) || (float) $amount_raw < 0) {
    $_SESSION["error"] = "Please enter a valid payment amount.";
    header("Location: " . $redirect_target);
    exit;
}

$payment_amount = round((float) $amount_raw, 2);

// Start database transaction with pessimistic row locking
mysqli_begin_transaction($conn);

try {
    // 1. Lock and fetch invoice/bill record
    $sql = "SELECT id, order_id, invoice_number, subtotal, discount, tax_type, tax_input, tax, total_amount, payment_status
            FROM bills
            WHERE id = ?
            FOR UPDATE";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $bill = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$bill) {
        throw new Exception("Invoice record not found.");
    }

    // Waiters handle only the invoices of their own orders
    if ($_SESSION["role"] === "waiter") {
        $owner_stmt = mysqli_prepare($conn, "SELECT waiter_id FROM orders WHERE id = ?");
        mysqli_stmt_bind_param($owner_stmt, "i", $bill["order_id"]);
        mysqli_stmt_execute($owner_stmt);
        $owner = mysqli_fetch_assoc(mysqli_stmt_get_result($owner_stmt));
        if ((int) ($owner["waiter_id"] ?? 0) !== $acting_user_id) {
            $redirect_target = "index.php";
            throw new Exception("Access denied: this invoice belongs to another waiter's order.");
        }
    }

    if ($bill["payment_status"] === "paid") {
        throw new Exception("This invoice is already fully paid and settled.");
    }

    // 2. Lock and check existing payments
    $calc_stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(amount), 0) AS total_paid FROM invoice_payments WHERE bill_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($calc_stmt, "i", $id);
    mysqli_stmt_execute($calc_stmt);
    $pay_stats = mysqli_fetch_assoc(mysqli_stmt_get_result($calc_stmt));

    $current_paid = round((float) $pay_stats["total_paid"], 2);
    $subtotal = round((float) $bill["subtotal"], 2);

    $final_invoice_total = round((float) $bill["total_amount"], 2);

    // 3. No money held yet: apply discount and tax. After a refund or write-off the total stays as it is
    if ($current_paid <= 0 && !bill_amount_is_final($conn, $id)) {
        $discount_raw = trim($_POST["discount"] ?? "0");
        $tax_type = $bill["tax_type"];
        $tax_input_raw = $bill["tax_input"];
        // Waiters collect the tax that is already on the invoice; only an admin can change it
        if ($_SESSION["role"] === "admin") {
            $tax_type = trim($_POST["tax_type"] ?? $tax_type);
            $tax_input_raw = trim($_POST["tax_input"] ?? $tax_input_raw);
        }

        if (!is_numeric($discount_raw) || (float)$discount_raw < 0) {
            throw new Exception("Discount amount must be a non-negative number.");
        }
        $discount = round((float)$discount_raw, 2);

        if ($discount > $subtotal) {
            throw new Exception("Discount (Rs. " . number_format($discount, 2) . ") cannot exceed the order subtotal amount of Rs. " . number_format($subtotal, 2) . ".");
        }

        $discount_reason = mb_substr(trim((string) ($_POST["discount_reason"] ?? "")), 0, 255);
        if ($discount > 0) {
            $waiter_limit = round($subtotal * WAITER_MAX_DISCOUNT_PERCENT / 100, 2);
            if ($_SESSION["role"] !== "admin" && $discount > $waiter_limit) {
                throw new Exception("Waiters can give at most " . WAITER_MAX_DISCOUNT_PERCENT . "% discount (Rs. " . number_format($waiter_limit, 2) . " on this invoice). Please ask an admin to collect this payment.");
            }
            if ($discount_reason === "") {
                throw new Exception("Please enter a reason for the discount.");
            }
        }

        if (!in_array($tax_type, ["manual", "percentage"], true)) {
            $tax_type = "percentage";
        }

        if (!is_numeric($tax_input_raw) || (float)$tax_input_raw < 0) {
            throw new Exception("Tax / Surcharge input must be a non-negative number.");
        }
        $tax_input = round((float)$tax_input_raw, 2);

        if ($tax_input > 99999999.99) {
            throw new Exception("Tax / Surcharge exceeds the maximum permitted limit of 99,999,999.99.");
        }

        // Percentage tax is calculated on the subtotal before discount
        $tax = $tax_type === "manual" ? $tax_input : percentage_of($subtotal, $tax_input);
        $final_invoice_total = round($subtotal - $discount + $tax, 2);
        if ($tax > 99999999.99 || $final_invoice_total > 99999999.99) {
            throw new Exception("Total invoice amount exceeds the maximum permitted limit of 99,999,999.99.");
        }

        // Atomically update bills record with the finalized adjustments and total
        $upd_bill = mysqli_prepare($conn, "UPDATE bills SET discount = ?, tax_type = ?, tax_input = ?, tax = ?, total_amount = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd_bill, "dsdddi", $discount, $tax_type, $tax_input, $tax, $final_invoice_total, $id);
        if (!mysqli_stmt_execute($upd_bill)) {
            throw new Exception("Failed to update invoice adjustments: " . mysqli_error($conn));
        }
        if ($tax !== round((float) $bill["tax"], 2)) {
            log_activity($conn, "tax changed", "invoice", $id, "Rs. " . number_format((float) $bill["tax"], 2) . " to Rs. " . number_format($tax, 2));
        }
        if ($discount > 0) {
            log_bill_adjustment($conn, $id, "discount", $discount, $discount_reason);
            log_activity($conn, "discount", "invoice", $id, "Rs. " . number_format($discount, 2) . ". Reason: $discount_reason");
        }
    }

    // 4. Validate remaining balance and payment amount
    $remaining_balance = round(max(0, $final_invoice_total - $current_paid), 2);

    if ($payment_amount > $remaining_balance) {
        throw new Exception("Payment amount (Rs. " . number_format($payment_amount, 2) . ") exceeds remaining invoice balance (Rs. " . number_format($remaining_balance, 2) . "). Overpayments are strictly prohibited.");
    }

    // Nothing left to collect (for example a 100% discount): close the invoice without a payment
    if ($remaining_balance <= 0) {
        sync_bill_payment_status($conn, $id, (int) $bill["order_id"]);
        mysqli_commit($conn);
        $_SESSION["flash_success"] = "Nothing was due on " . ($bill["invoice_number"] ?: "#INV-" . $id) . ", so it is now settled.";
        finish_form($redirect_target);
    }

    if ($payment_amount < 0.01) {
        throw new Exception("Payment amount must be at least Rs. 0.01.");
    }

    // 5. Fetch and validate selected payment method (must be active)
    $pm_stmt = mysqli_prepare($conn, "SELECT id, name, classification, status FROM payment_methods WHERE id = ?");
    mysqli_stmt_bind_param($pm_stmt, "i", $method_id);
    mysqli_stmt_execute($pm_stmt);
    $method = mysqli_fetch_assoc(mysqli_stmt_get_result($pm_stmt));

    if (!$method || $method["status"] !== "active") {
        throw new Exception("Selected payment method is inactive or invalid. Please select an active method.");
    }

    // 6. Record payment in invoice_payments with method name & classification snapshots
    $ins_sql = "INSERT INTO invoice_payments
                (bill_id, payment_method_id, payment_method_name, classification, amount, payment_date, transaction_ref, notes, created_by)
                VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?)";
    $ins_stmt = mysqli_prepare($conn, $ins_sql);
    mysqli_stmt_bind_param(
        $ins_stmt, 
        "iissdssi", 
        $id, 
        $method_id, 
        $method["name"], 
        $method["classification"], 
        $payment_amount, 
        $transaction_ref, 
        $notes, 
        $acting_user_id
    );

    if (!mysqli_stmt_execute($ins_stmt)) {
        throw new Exception("Failed to record invoice payment receipt: " . mysqli_error($conn));
    }

    if ($method["classification"] === "Cash") {
        record_cash_movement($conn, $method_id, "sale", $payment_amount, $id, $bill["invoice_number"] ?: "#INV-" . $id);
    }

    // 7. Check if invoice is now fully settled
    $new_total_paid = round($current_paid + $payment_amount, 2);
    $is_fully_paid = sync_bill_payment_status($conn, $id, (int) $bill["order_id"]);

    mysqli_commit($conn);

    $inv_ref = !empty($bill["invoice_number"]) ? $bill["invoice_number"] : "#INV-" . $id;
    $remaining_after = round(max(0, $final_invoice_total - $new_total_paid), 2);
    
    $_SESSION["flash_success"] = "Payment of Rs. " . number_format($payment_amount, 2) . " via " . $method["name"] . " recorded successfully for " . $inv_ref . ($is_fully_paid ? " (Fully Settled)." : " (Remaining Balance: Rs. " . number_format($remaining_after, 2) . ").");
    finish_form($redirect_target);

} catch (Exception $e) {
    mysqli_rollback($conn);
    $_SESSION["error"] = $e->getMessage();
    header("Location: " . $redirect_target);
    exit;
}
