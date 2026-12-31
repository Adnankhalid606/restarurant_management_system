<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/shift-service.php";

requireRole(["admin"]);

$id = (int) ($_GET["id"] ?? 0);
if ($id <= 0) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$sql = "SELECT *
        FROM expenses
        WHERE id = ?";

$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$expense = mysqli_fetch_assoc($result);

if (!$expense) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf_token()) {
        csrf_failure_response();
    }

    $expense_head = preg_replace('/\s+/', ' ', trim($_POST["expense_head"] ?? ""));
    $description = preg_replace('/\s+/', ' ', trim($_POST["description"] ?? ""));
    $amount_raw = $_POST["amount"] ?? null;
    $expense_date = trim($_POST["expense_date"] ?? "");

    if ($expense_head === "") {
        $error = "Expense head / category is required.";
    } elseif ($amount_raw === null || is_array($amount_raw) || !is_scalar($amount_raw)) {
        $error = "Expense amount is required and must be a valid numeric amount.";
    } elseif (!preg_match('/^\d+(\.\d{1,2})?$/', trim((string) $amount_raw))) {
        $error = "Expense amount must be a valid positive number with at most 2 decimal places.";
    } elseif ((float) $amount_raw <= 0) {
        $error = "Expense amount must be strictly greater than zero.";
    } elseif ((float) $amount_raw > 99999999.99) {
        $error = "Expense amount exceeds the maximum permitted limit of 99,999,999.99.";
    } elseif ($expense_date === "") {
        $error = "Expense transaction date is required.";
    } elseif (!is_valid_date($expense_date)) {
        $error = "Please enter a valid expense date.";
    } elseif (!is_past_or_today($expense_date)) {
        $error = "The expense date cannot be in the future.";
    } else {
        $amount = round((float) $amount_raw, 2);

        try {
            $sql = "UPDATE expenses

                    SET expense_head = ?,
                        description = ?,
                        amount = ?,
                        expense_date = ?

                    WHERE id = ?";

            $stmt = mysqli_prepare($conn, $sql);

            mysqli_stmt_bind_param(
                $stmt,
                "ssdsi",
                $expense_head,
                $description,
                $amount,
                $expense_date,
                $id
            );

            mysqli_begin_transaction($conn);
            $lock_stmt = mysqli_prepare($conn, "SELECT id FROM expenses WHERE id = ? FOR UPDATE");
            mysqli_stmt_bind_param($lock_stmt, "i", $id);
            mysqli_stmt_execute($lock_stmt);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($lock_stmt))) {
                throw new RuntimeException("This expense was deleted in the meantime.");
            }
            mysqli_stmt_execute($stmt);
            set_counter_payment($conn, "expense", $id, posted_counter(), $amount, $expense_head . " (changed)");
            log_activity($conn, "edited", "expense", $id, sprintf(
                "Before: %s, Rs. %s, %s. After: %s, Rs. %s, %s",
                $expense["expense_head"], number_format((float) $expense["amount"], 2), $expense["expense_date"],
                $expense_head, number_format($amount, 2), $expense_date
            ));
            mysqli_commit($conn);

            header("Location: index.php");
            exit;
        } catch (mysqli_sql_exception $e) {
            mysqli_rollback($conn);
            $error = "Database error while updating expense voucher.";
        } catch (RuntimeException $e) {
            mysqli_rollback($conn);
            $error = $e->getMessage();
        }
    }
}

// Drawer this expense was paid from; a closed shift can no longer change
$counter_cash = get_reference_cash($conn, ["expense"], $id);
$open_drawers = array_column(get_open_shifts($conn), "payment_method_id", "id");
$closed_cash = array_sum(array_diff_key($counter_cash, $open_drawers));
$paid_from = (int) ($open_drawers[array_key_first($counter_cash) ?? 0] ?? 0);

$page_title = "Edit Expense #" . $expense["id"];
$active_menu = "expenses";

require_once "../includes/header.php";
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <span class="badge bg-light text-dark border font-monospace">
                #EXP-<?php echo str_pad($expense["id"], 3, '0', STR_PAD_LEFT); ?>
            </span>
            <span class="badge badge-subtle badge-status-completed">
                <i class="bi bi-receipt me-1"></i>Existing Voucher
            </span>
        </div>
        <h2 class="page-header-title">Edit Expense: <?php echo htmlspecialchars($expense["expense_head"], ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="page-header-subtitle">Update outlay amount, classification category, date or descriptive notes</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Expenses</span>
        </a>
        <form method="POST" action="delete.php" class="d-inline m-0 p-0" data-confirm="Delete Expense #EXP-<?php echo str_pad($expense["id"], 3, '0', STR_PAD_LEFT); ?>?" data-confirm-title="Delete expense" data-confirm-btn="Delete" data-confirm-reason="reason">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo $expense["id"]; ?>">
            <button type="submit" class="btn btn-outline-danger btn-sm d-inline-flex align-items-center gap-1">
                <i class="bi bi-trash"></i>
                <span>Delete</span>
            </button>
        </form>
</div>

<?php if ($error !== "") { ?>
    <div class="alert alert-danger d-flex align-items-center mb-4 shadow-sm" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5 me-2 flex-shrink-0"></i>
        <div>
            <strong>Validation Error:</strong> <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    </div>
<?php } ?>

<form method="POST">
    <?php echo csrf_field(); ?>
    <div class="row g-4 justify-content-center">
        <!-- Main Form Column -->
        <div class="col-12 col-lg-8">
            <div class="pos-card">
                <div class="pos-card-header d-flex justify-content-between align-items-center">
                    <span class="pos-card-title">
                        <i class="bi bi-pencil-square text-primary me-2"></i>Modify Expense Voucher Details
                    </span>
                    <span class="badge bg-light text-dark border">
                        ID #<?php echo $expense["id"]; ?>
                    </span>
                </div>
                <div class="pos-card-body p-4">
                    <div class="row g-3">
                        <!-- Expense Head -->
                        <div class="col-12 col-md-6">
                            <label for="expenseHead" class="form-label pos-form-label">
                                Expense Head / Category <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0">
                                    <i class="bi bi-tag text-muted"></i>
                                </span>
                                <input
                                    type="text"
                                    class="form-control pos-form-control border-start-0"
                                    id="expenseHead"
                                    name="expense_head"
                                    list="expenseHeadSuggestions"
                                    value="<?php echo htmlspecialchars($expense["expense_head"], ENT_QUOTES, 'UTF-8'); ?>"
                                    required
                                >
                                <datalist id="expenseHeadSuggestions">
                                    <option value="Electricity">
                                    <option value="Natural Gas / Fuel">
                                    <option value="Water &amp; Sanitation">
                                    <option value="Commercial Rent">
                                    <option value="Equipment Maintenance">
                                    <option value="Kitchen Supplies &amp; Cleaning">
                                    <option value="Packaging &amp; Disposables">
                                    <option value="Marketing &amp; Social Media">
                                    <option value="Staff Welfare &amp; Refreshments">
                                    <option value="Waste Disposal">
                                    <option value="Miscellaneous">
                                </datalist>
                            </div>
                            <div class="form-text text-muted small">Standard expense category for financial classification.</div>
                        </div>

                        <!-- Amount -->
                        <div class="col-12 col-md-6">
                            <label for="expenseAmount" class="form-label pos-form-label">
                                Amount (Rs.) <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 text-muted">
                                    Rs.
                                </span>
                                <input
                                    type="number"
                                    class="form-control pos-form-control border-start-0 text-end font-monospace"
                                    id="expenseAmount"
                                    name="amount"
                                    step="0.01"
                                    min="0.01"
                                    value="<?php echo htmlspecialchars($expense["amount"], ENT_QUOTES, 'UTF-8'); ?>"
                                    required
                                >
                            </div>
                            <div class="form-text text-muted small">Financial outlay value in PKR.</div>
                        </div>

                        <!-- Expense Date -->
                        <div class="col-12 col-md-6">
                            <label for="expenseDate" class="form-label pos-form-label">
                                Expense Date <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0">
                                    <i class="bi bi-calendar-event text-muted"></i>
                                </span>
                                <input
                                    type="date"
                                    class="form-control pos-form-control border-start-0"
                                    id="expenseDate"
                                    name="expense_date"
                                    max="<?php echo date('Y-m-d'); ?>"
                                    value="<?php echo htmlspecialchars($expense["expense_date"], ENT_QUOTES, 'UTF-8'); ?>"
                                    required
                                >
                            </div>
                            <div class="form-text text-muted small">Effective date for financial reconciliation.</div>
                        </div>

                        <!-- Description / Particulars -->
                        <div class="col-12">
                            <label for="expenseDescription" class="form-label pos-form-label">
                                Description / Particulars
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 align-items-start pt-2">
                                    <i class="bi bi-card-text text-muted"></i>
                                </span>
                                <textarea
                                    class="form-control pos-form-control border-start-0"
                                    id="expenseDescription"
                                    name="description"
                                    rows="3"
                                    placeholder="Enter expense details or vendor notes..."
                                ><?php echo htmlspecialchars($expense["description"] ?? "", ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                            <div class="form-text text-muted small">Optional particulars, invoice/bill numbers, or notes.</div>
                        </div>

                        <div class="col-12">
                            <?php if ($closed_cash != 0) { ?>
                                <div class="form-text text-muted small">Rs. <?php echo number_format(-$closed_cash, 2); ?> was paid from the cash counter during a shift that is already closed. Changes here do not alter that shift.</div>
                            <?php } else {
                                render_counter_select($conn, $error !== "" ? posted_counter() : $paid_from);
                            } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar Actions Column -->
        <div class="col-12 col-lg-4">
            <!-- Action Card -->
            <div class="pos-card mb-4">
                <div class="pos-card-header">
                    <span class="pos-card-title">
                        <i class="bi bi-save2 text-primary me-2"></i>Update Voucher
                    </span>
                </div>
                <div class="pos-card-body p-3">
                    <p class="text-muted small mb-3">
                        Updating this entry adjusts the historical ledger and updates consolidated Profit &amp; Loss totals.
                    </p>
                    <div class="d-flex flex-column gap-2">
                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold d-inline-flex align-items-center justify-content-center gap-2 shadow-sm">
                            <i class="bi bi-check2-circle fs-5"></i>
                            <span>Update Expense</span>
                        </button>
                        <a href="index.php" class="btn btn-outline-secondary w-100 py-2">
                            Cancel
                        </a>
                    </div>
                </div>
            </div>

            <!-- Ledger Audit Card -->
            <div class="pos-card">
                <div class="pos-card-header">
                    <span class="pos-card-title">
                        <i class="bi bi-shield-check text-secondary me-2"></i>Ledger Record
                    </span>
                </div>
                <div class="pos-card-body p-3">
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="text-muted small">Voucher ID</span>
                        <span class="font-monospace fw-semibold text-dark">#EXP-<?php echo str_pad($expense["id"], 3, '0', STR_PAD_LEFT); ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <span class="text-muted small">Category</span>
                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($expense["expense_head"], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center py-2">
                        <span class="text-muted small">Current Value</span>
                        <span class="fw-bold text-danger font-monospace">Rs. <?php echo number_format((float)$expense["amount"], 2); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<?php

require_once "../includes/footer.php";

?>