<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/purchase-service.php";
require_once "../includes/shift-service.php";

requireRole(["admin"]);

$id = (int) ($_GET["id"] ?? 0);
$stmt = mysqli_prepare($conn, "SELECT purchases.*, suppliers.name AS supplier_name
    FROM purchases LEFT JOIN suppliers ON suppliers.id = purchases.supplier_id
    WHERE purchases.id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$purchase = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$purchase) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$po_number = "#PO-" . str_pad((string) $id, 3, "0", STR_PAD_LEFT);
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        csrf_failure_response();
    }
    stop_duplicate_submit();

    $amount_raw = trim((string) ($_POST["amount"] ?? ""));
    $method_id = (int) ($_POST["payment_method_id"] ?? 0);
    $notes = mb_substr(trim((string) ($_POST["notes"] ?? "")), 0, 255);

    mysqli_begin_transaction($conn);
    try {
        // Lock the purchase and work out the balance from the current amounts
        $stmt = mysqli_prepare($conn, "SELECT total_amount FROM purchases WHERE id = ? FOR UPDATE");
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $locked = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$locked) {
            throw new RuntimeException("Purchase not found.");
        }
        $due = round((float) $locked["total_amount"] - get_purchase_net_paid($conn, $id), 2);
        if ($due == 0) {
            throw new RuntimeException("This purchase is already settled.");
        }
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount_raw) || (float) $amount_raw <= 0) {
            throw new RuntimeException("Please enter a valid amount greater than zero.");
        }
        $amount = round((float) $amount_raw, 2);
        if ($amount > abs($due)) {
            throw new RuntimeException("The amount cannot be more than the open balance of Rs. " . number_format(abs($due), 2) . ".");
        }

        $stmt = mysqli_prepare($conn, "SELECT classification FROM payment_methods WHERE id = ? AND status = 'active'");
        mysqli_stmt_bind_param($stmt, "i", $method_id);
        mysqli_stmt_execute($stmt);
        $method = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$method) {
            throw new RuntimeException("Please select a valid payment method.");
        }

        add_purchase_payment($conn, $id, $due > 0 ? $amount : -$amount, $method_id, $notes);
        if ($method["classification"] === "Cash") {
            record_cash_movement($conn, $method_id, "supplier", $due > 0 ? -$amount : $amount, $id, $po_number . ($notes !== "" ? ": $notes" : ""));
        }
        sync_purchase_payment_status($conn, $id);
        log_activity($conn, $due > 0 ? "supplier paid" : "supplier refund", "purchase", $id, "Rs. " . number_format($amount, 2) . ($notes !== "" ? ". $notes" : ""));
        mysqli_commit($conn);

        $left = round(abs($due) - $amount, 2);
        $_SESSION["flash_success"] = "Rs. " . number_format($amount, 2) . ($due > 0 ? " paid for " : " received back for ") . $po_number
            . ($left > 0 ? ". Remaining: Rs. " . number_format($left, 2) . "." : ". It is now fully settled.");
        finish_form("view.php?id=" . $id);
    } catch (mysqli_sql_exception $e) {
        mysqli_rollback($conn);
        throw $e;
    } catch (RuntimeException $e) {
        mysqli_rollback($conn);
        $error = $e->getMessage();
    }
}

$paid = get_purchase_net_paid($conn, $id);
$due = round((float) $purchase["total_amount"] - $paid, 2);
if ($due == 0 && $error === "") {
    // Nothing to pay (for example free goods): make sure the status says so
    sync_purchase_payment_status($conn, $id);
    $_SESSION["error"] = "Purchase $po_number is already settled.";
    header("Location: view.php?id=" . $id);
    exit;
}
$is_refund = $due < 0;
$methods = mysqli_fetch_all(mysqli_query($conn, "SELECT id, name, classification FROM payment_methods WHERE status = 'active' ORDER BY name"), MYSQLI_ASSOC);

$page_title = ($is_refund ? "Refund from Supplier " : "Pay Purchase ") . $po_number;
$active_menu = "purchases";
require_once "../includes/header.php";
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title"><?php echo htmlspecialchars($page_title, ENT_QUOTES, "UTF-8"); ?></h2>
        <p class="page-header-subtitle"><?php echo htmlspecialchars($purchase["supplier_name"] ?? "Supplier", ENT_QUOTES, "UTF-8"); ?> &bull; <?php echo formatDate($purchase["purchase_date"]); ?></p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="view.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Purchase</span>
        </a>
    </div>
</div>

<?php if ($error !== "") { ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <div><?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?></div>
    </div>
<?php } ?>

<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="pos-card shadow-sm">
            <div class="pos-card-header">
                <span class="pos-card-title">
                    <i class="bi bi-credit-card text-success me-2"></i><?php echo $is_refund ? "Money Received Back" : "Payment to Supplier"; ?>
                </span>
            </div>
            <div class="pos-card-body p-4">
                <div class="p-3 bg-light rounded border mb-4">
                    <div class="d-flex justify-content-between py-1 border-bottom">
                        <span class="text-muted small">Purchase total<?php echo $is_refund ? " after returns" : ""; ?>:</span>
                        <span class="font-monospace">Rs. <?php echo number_format((float) $purchase["total_amount"], 2); ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-1 border-bottom">
                        <span class="text-muted small">Paid so far:</span>
                        <span class="font-monospace">Rs. <?php echo number_format($paid, 2); ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-1 fw-bold">
                        <span><?php echo $is_refund ? "Supplier owes you:" : "Remaining balance:"; ?></span>
                        <span class="font-monospace">Rs. <?php echo number_format(abs($due), 2); ?></span>
                    </div>
                </div>

                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label for="payAmount" class="form-label pos-form-label"><?php echo $is_refund ? "Amount received" : "Amount paid now"; ?> <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text bg-light text-muted">Rs.</span>
                            <input type="number" class="form-control font-monospace fw-bold" id="payAmount" name="amount" step="0.01" min="0.01"
                                   max="<?php echo number_format(abs($due), 2, ".", ""); ?>"
                                   value="<?php echo htmlspecialchars((string) ($_POST["amount"] ?? number_format(abs($due), 2, ".", "")), ENT_QUOTES, "UTF-8"); ?>" required>
                        </div>
                        <?php if (!$is_refund) { ?>
                            <div class="form-text text-muted small">Enter a smaller amount for a part payment. The rest stays open.</div>
                        <?php } ?>
                    </div>
                    <div class="mb-3">
                        <label for="payMethod" class="form-label pos-form-label">Payment method <span class="text-danger">*</span></label>
                        <select class="form-select pos-form-control" id="payMethod" name="payment_method_id" required>
                            <?php foreach ($methods as $method) { ?>
                                <option value="<?php echo $method["id"]; ?>" <?php echo (int) ($_POST["payment_method_id"] ?? 0) === (int) $method["id"] ? "selected" : ""; ?>><?php echo htmlspecialchars($method["name"] . drawer_hint($conn, $method), ENT_QUOTES, "UTF-8"); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="payNotes" class="form-label pos-form-label">Note <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control pos-form-control" id="payNotes" name="notes" maxlength="255" value="<?php echo htmlspecialchars((string) ($_POST["notes"] ?? ""), ENT_QUOTES, "UTF-8"); ?>" placeholder="e.g. receipt number">
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <a href="view.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary px-3">Cancel</a>
                        <button type="submit" class="btn btn-success px-4 d-inline-flex align-items-center gap-1">
                            <i class="bi bi-check2-circle"></i>
                            <span><?php echo $is_refund ? "Save Refund" : "Save Payment"; ?></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once "../includes/footer.php"; ?>
