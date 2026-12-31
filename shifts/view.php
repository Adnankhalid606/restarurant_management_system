<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/shift-service.php";

requireRole(["admin", "waiter"]);

const SHOWN_MOVEMENTS = 500;

$user_id = (int) $_SESSION["user_id"];
$is_admin = $_SESSION["role"] === "admin";
$id = (int) ($_GET["id"] ?? 0);

$stmt = mysqli_prepare($conn, "SELECT cash_shifts.*, opener.name AS opened_name, closer.name AS closed_name, payment_methods.name AS drawer,
        (SELECT cash_left FROM cash_shifts earlier WHERE earlier.id < cash_shifts.id AND earlier.payment_method_id = cash_shifts.payment_method_id ORDER BY earlier.id DESC LIMIT 1) AS previous_left
    FROM cash_shifts
    JOIN payment_methods ON payment_methods.id = cash_shifts.payment_method_id
    JOIN users opener ON opener.id = cash_shifts.opened_by
    LEFT JOIN users closer ON closer.id = cash_shifts.closed_by
    WHERE cash_shifts.id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$shift = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$is_open = $shift && $shift["closed_at"] === null;

// Waiters see their own shifts, and only once the cash has been counted
$is_own = $shift && in_array($user_id, [(int) $shift["opened_by"], (int) $shift["closed_by"]], true);
if (!$shift || (!$is_admin && ($is_open || !$is_own))) {
    $_SESSION["error"] = !$shift || !$is_own ? "Shift not found." : "The details are shown after the cash has been counted.";
    header("Location: index.php");
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT type, COUNT(*) AS entries, SUM(amount) AS total FROM cash_movements WHERE shift_id = ? GROUP BY type ORDER BY type");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$totals = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$stmt = mysqli_prepare($conn, "SELECT cash_movements.*, users.name AS user_name FROM cash_movements
    LEFT JOIN users ON users.id = cash_movements.created_by
    WHERE shift_id = ? ORDER BY cash_movements.id DESC LIMIT " . SHOWN_MOVEMENTS);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$movements = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$opening = (float) $shift["opening_cash"];
$expected = $is_open ? get_expected_cash($conn, $shift) : (float) $shift["expected_cash"];
$opening_gap = $shift["previous_left"] === null ? 0.0 : round($opening - (float) $shift["previous_left"], 2);
$record_pages = [
    "sale" => "../invoices/view.php?id=",
    "refund" => "../invoices/view.php?id=",
    "supplier" => "../purchases/view.php?id=",
    "expense" => "../expenses/edit.php?id=",
    "salary" => "../salary/edit.php?id=",
];
$signed = fn(float $amount): string => ($amount < 0 ? "&minus;" : "+") . " Rs. " . number_format(abs($amount), 2);

$page_title = "Cash Shift #$id";
$active_menu = "shifts";
require_once "../includes/header.php";
?>

<?php require "../includes/flash-messages.php"; ?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title"><?php echo htmlspecialchars($shift["drawer"], ENT_QUOTES, "UTF-8"); ?>: Shift #<?php echo $id; ?></h2>
        <p class="page-header-subtitle">
            Opened <?php echo formatDateTime($shift["opened_at"]); ?> by <?php echo htmlspecialchars($shift["opened_name"], ENT_QUOTES, "UTF-8"); ?>
            <?php if (!$is_open) { ?>
                &bull; closed <?php echo formatDateTime($shift["closed_at"]); ?> by <?php echo htmlspecialchars($shift["closed_name"], ENT_QUOTES, "UTF-8"); ?>
            <?php } ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2 d-print-none">
        <a href="index.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Cash Shift</span>
        </a>
        <button type="button" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1" onclick="window.print()">
            <i class="bi bi-printer"></i>
            <span>Print</span>
        </button>
    </div>
</div>

<?php if ($opening_gap != 0) { ?>
    <div class="alert alert-warning py-2 px-3 mb-4" role="status">
        This shift was opened with Rs. <?php echo number_format(abs($opening_gap), 2) . ($opening_gap < 0 ? " less" : " more"); ?> than the previous shift left in this drawer (Rs. <?php echo number_format((float) $shift["previous_left"], 2); ?>).
    </div>
<?php } ?>

<div class="row g-4 mb-4">
    <div class="col-12 col-lg-6">
        <div class="pos-card h-100">
            <div class="pos-card-header d-flex justify-content-between align-items-center">
                <span class="pos-card-title"><i class="bi bi-cash-stack text-primary me-2"></i>Summary</span>
                <?php echo $is_open
                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle">Open</span>'
                    : cash_difference_badge(round((float) $shift["counted_cash"] - $expected, 2)); ?>
            </div>
            <div class="pos-card-body p-4">
                <dl class="row mb-0">
                    <dt class="col-7 fw-normal text-muted">Opening cash</dt>
                    <dd class="col-5 text-end font-monospace">Rs. <?php echo number_format($opening, 2); ?></dd>
                    <?php foreach ($totals as $row) { ?>
                        <dt class="col-7 fw-normal text-muted"><?php echo CASH_MOVEMENT_LABELS[$row["type"]]; ?> (<?php echo $row["entries"]; ?>)</dt>
                        <dd class="col-5 text-end font-monospace"><?php echo $signed((float) $row["total"]); ?></dd>
                    <?php } ?>
                    <dt class="col-7 border-top pt-2">Should be in the drawer</dt>
                    <dd class="col-5 text-end font-monospace fw-bold border-top pt-2">Rs. <?php echo number_format($expected, 2); ?></dd>
                    <?php if (!$is_open) { ?>
                        <dt class="col-7">Counted</dt>
                        <dd class="col-5 text-end font-monospace fw-bold">Rs. <?php echo number_format((float) $shift["counted_cash"], 2); ?></dd>
                        <dt class="col-7 fw-normal text-muted">Left for the next shift</dt>
                        <dd class="col-5 text-end font-monospace">Rs. <?php echo number_format((float) $shift["cash_left"], 2); ?></dd>
                        <dt class="col-7 fw-normal text-muted">Handed over</dt>
                        <dd class="col-5 text-end font-monospace mb-0">Rs. <?php echo number_format((float) $shift["counted_cash"] - (float) $shift["cash_left"], 2); ?></dd>
                    <?php } ?>
                </dl>
                <?php foreach (["Opening note" => $shift["opening_note"], "Closing note" => $shift["closing_note"]] as $label => $note) {
                    if ($note !== "") { ?>
                        <p class="small mt-3 mb-0 text-break"><span class="text-muted"><?php echo $label; ?>:</span> <?php echo htmlspecialchars($note, ENT_QUOTES, "UTF-8"); ?></p>
                    <?php }
                } ?>
            </div>
        </div>
    </div>
    <?php if ($is_admin && !$is_open) { ?>
        <div class="col-12 col-lg-6 d-print-none">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-pencil-square text-primary me-2"></i>Correct the Count</span>
                </div>
                <div class="pos-card-body p-4">
                    <form method="POST" action="action.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="recount">
                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label for="recounted" class="form-label pos-form-label">Cash counted (Rs.) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control pos-form-control font-monospace" id="recounted" name="counted_cash" min="0" max="99999999.99" step="0.01" value="<?php echo $shift["counted_cash"]; ?>" required>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="releft" class="form-label pos-form-label">Left in the drawer (Rs.) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control pos-form-control font-monospace" id="releft" name="cash_left" min="0" max="99999999.99" step="0.01" value="<?php echo $shift["cash_left"]; ?>" required>
                            </div>
                            <div class="col-12">
                                <label for="recountReason" class="form-label pos-form-label">Reason <span class="text-danger">*</span></label>
                                <input type="text" class="form-control pos-form-control" id="recountReason" name="reason" minlength="3" maxlength="255" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-outline-primary">Save Correction</button>
                        <p class="form-text text-muted mt-3 mb-0">For a typing or counting mistake. The old amounts stay in the activity log.</p>
                    </form>
                </div>
            </div>
        </div>
    <?php } ?>
</div>

<div class="pos-card">
    <div class="pos-card-header d-flex justify-content-between align-items-center">
        <span class="pos-card-title"><i class="bi bi-list-ul text-primary me-2"></i>Cash In and Out</span>
        <?php if (count($movements) === SHOWN_MOVEMENTS) { ?>
            <span class="text-muted small">Newest <?php echo SHOWN_MOVEMENTS; ?> shown; the summary includes all</span>
        <?php } ?>
    </div>
    <div class="pos-card-body p-0">
        <?php if (!$movements) { ?>
            <p class="text-center text-muted small py-5 mb-0">No cash went in or out during this shift.</p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">When</th>
                            <th>What</th>
                            <th style="min-width: 200px;">Details</th>
                            <th>Entered by</th>
                            <th class="pe-3 text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($movements as $row) {
                            $note = htmlspecialchars($row["note"], ENT_QUOTES, "UTF-8"); ?>
                            <tr>
                                <td class="ps-3 small text-nowrap"><?php echo formatDateTime($row["created_at"]); ?></td>
                                <td class="small"><?php echo CASH_MOVEMENT_LABELS[$row["type"]]; ?></td>
                                <td class="small text-break">
                                    <?php echo $is_admin && $row["reference_id"] !== null
                                        ? '<a href="' . $record_pages[$row["type"]] . $row["reference_id"] . '">' . $note . "</a>"
                                        : $note; ?>
                                </td>
                                <td class="small"><?php echo htmlspecialchars($row["user_name"] ?? "Former employee", ENT_QUOTES, "UTF-8"); ?></td>
                                <td class="pe-3 text-end font-monospace text-nowrap <?php echo $row["amount"] < 0 ? "text-danger" : "text-success"; ?>"><?php echo $signed((float) $row["amount"]); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>
</div>

<?php require_once "../includes/footer.php"; ?>
