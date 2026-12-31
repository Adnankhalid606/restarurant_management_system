<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/pagination.php";
require_once "../includes/shift-service.php";

requireRole(["admin", "waiter"]);

$user_id = (int) $_SESSION["user_id"];
$is_admin = $_SESSION["role"] === "admin";

$shift = get_open_shift($conn);
$can_manage = $shift && ($is_admin || (int) $shift["opened_by"] === $user_id);
$last_left = 0.0;
if ($shift) {
    $stmt = mysqli_prepare($conn, "SELECT name FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $shift["opened_by"]);
    mysqli_stmt_execute($stmt);
    $opened_by = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["name"];
    $expected = get_expected_cash($conn, $shift);
} else {
    $last_left = (float) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT cash_left FROM cash_shifts ORDER BY id DESC LIMIT 1"))["cash_left"] ?? 0);
}

// Waiters see only the shifts they opened or closed themselves
$where = "WHERE closed_at IS NOT NULL" . ($is_admin ? "" : " AND (opened_by = $user_id OR closed_by = $user_id)");
$total = (int) mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM cash_shifts $where"))["total"];
$pg = get_pagination_params();
$pagination = finalize_pagination($total, $pg["page"], $pg["per_page"]);
$stmt = mysqli_prepare($conn, "SELECT cash_shifts.*, opener.name AS opened_name, closer.name AS closed_name
    FROM cash_shifts
    JOIN users opener ON opener.id = cash_shifts.opened_by
    JOIN users closer ON closer.id = cash_shifts.closed_by
    $where ORDER BY cash_shifts.id DESC LIMIT ? OFFSET ?");
mysqli_stmt_bind_param($stmt, "ii", $pagination["per_page"], $pagination["offset"]);
mysqli_stmt_execute($stmt);
$history = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$page_title = "Cash Shift";
$active_menu = "shifts";
require_once "../includes/header.php";
?>

<?php require "../includes/flash-messages.php"; ?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Cash Shift</h2>
        <p class="page-header-subtitle">Open the counter with a known amount, count it at the end, and see at once if cash is missing</p>
    </div>
</div>

<div class="row g-4 mb-4">
    <?php if (!$shift) { ?>
        <div class="col-12 col-lg-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-cash-stack text-primary me-2"></i>Open a Shift</span>
                </div>
                <div class="pos-card-body p-4">
                    <form method="POST" action="action.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="open">
                        <label for="openingCash" class="form-label pos-form-label">Cash in the counter now <span class="text-danger">*</span></label>
                        <div class="input-group mb-1">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" class="form-control pos-form-control font-monospace" id="openingCash" name="opening_cash" min="0" max="99999999.99" step="0.01" value="<?php echo number_format($last_left, 2, ".", ""); ?>" required>
                        </div>
                        <p class="form-text text-muted mb-3">Count it before you open.<?php echo $pagination["total_records"] || $last_left > 0 ? " The last shift left Rs. " . number_format($last_left, 2) . "." : ""; ?></p>
                        <label for="openingNote" class="form-label pos-form-label">Note</label>
                        <input type="text" class="form-control pos-form-control mb-3" id="openingNote" name="note" maxlength="255">
                        <button type="submit" class="btn btn-primary">Open Shift</button>
                    </form>
                </div>
            </div>
        </div>
    <?php } else { ?>
        <div class="col-12 col-lg-6">
            <div class="pos-card h-100">
                <div class="pos-card-header d-flex justify-content-between align-items-center">
                    <span class="pos-card-title"><i class="bi bi-cash-stack text-primary me-2"></i>Shift #<?php echo $shift["id"]; ?></span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Open</span>
                </div>
                <div class="pos-card-body p-4">
                    <dl class="row mb-3">
                        <dt class="col-6 fw-normal text-muted">Opened by</dt>
                        <dd class="col-6 text-end"><?php echo htmlspecialchars($opened_by, ENT_QUOTES, "UTF-8"); ?></dd>
                        <dt class="col-6 fw-normal text-muted">Opened</dt>
                        <dd class="col-6 text-end"><?php echo formatDateTime($shift["opened_at"]); ?></dd>
                        <?php if ($can_manage) { ?>
                            <dt class="col-6 fw-normal text-muted">Opening cash</dt>
                            <dd class="col-6 text-end font-monospace">Rs. <?php echo number_format((float) $shift["opening_cash"], 2); ?></dd>
                        <?php } ?>
                        <?php if ($is_admin) { ?>
                            <dt class="col-6">Should be in the counter</dt>
                            <dd class="col-6 text-end font-monospace fw-bold">Rs. <?php echo number_format($expected, 2); ?></dd>
                        <?php } ?>
                    </dl>
                    <?php if ($can_manage) { ?>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="close.php" class="btn btn-primary">Count and Close</a>
                            <?php if ($is_admin) { ?>
                                <a href="view.php?id=<?php echo $shift["id"]; ?>" class="btn btn-outline-secondary">View Details</a>
                            <?php } ?>
                        </div>
                        <?php if (!$is_admin) { ?>
                            <p class="form-text text-muted mt-3 mb-0">The expected amount is shown after you have counted the cash.</p>
                        <?php } ?>
                    <?php } else { ?>
                        <p class="text-muted small mb-0">Your cash payments are added to this shift. It is closed by an admin or by the person who opened it.</p>
                    <?php } ?>
                </div>
            </div>
        </div>
        <?php if ($can_manage) { ?>
            <div class="col-12 col-lg-6">
                <div class="pos-card h-100">
                    <div class="pos-card-header">
                        <span class="pos-card-title"><i class="bi bi-arrow-left-right text-primary me-2"></i>Add or Take Out Cash</span>
                    </div>
                    <div class="pos-card-body p-4">
                        <form method="POST" action="action.php">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="move">
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-sm-6">
                                    <label for="moveType" class="form-label pos-form-label">What happened <span class="text-danger">*</span></label>
                                    <select class="form-select pos-form-control" id="moveType" name="type" required>
                                        <option value="cash_out">Cash taken out</option>
                                        <option value="cash_in">Cash added</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="moveAmount" class="form-label pos-form-label">Amount (Rs.) <span class="text-danger">*</span></label>
                                    <input type="number" class="form-control pos-form-control font-monospace" id="moveAmount" name="amount" min="0.01" max="99999999.99" step="0.01" required>
                                </div>
                                <div class="col-12">
                                    <label for="moveReason" class="form-label pos-form-label">Reason <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control pos-form-control" id="moveReason" name="reason" minlength="3" maxlength="255" placeholder="e.g. Given to owner, change brought from bank" required>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-outline-primary">Save</button>
                            <p class="form-text text-muted mt-3 mb-0">Customer payments, supplier payments, expenses and salaries are added by themselves. Do not enter them here again.</p>
                        </form>
                    </div>
                </div>
            </div>
        <?php } ?>
    <?php } ?>
</div>

<div class="pos-card">
    <div class="pos-card-header">
        <span class="pos-card-title"><i class="bi bi-clock-history text-primary me-2"></i><?php echo $is_admin ? "Closed Shifts" : "My Closed Shifts"; ?></span>
    </div>
    <div class="pos-card-body p-0">
        <?php if (!$history) { ?>
            <div class="text-center py-5">
                <h5 class="fw-semibold text-dark">No closed shifts yet</h5>
                <p class="text-muted small mb-0">Each shift appears here after its cash has been counted.</p>
            </div>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">Shift</th>
                            <th>Opened</th>
                            <th>Closed</th>
                            <th class="text-end">Expected</th>
                            <th class="text-end">Counted</th>
                            <th>Result</th>
                            <th class="pe-3 text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $row) { ?>
                            <tr>
                                <td class="ps-3 fw-semibold">#<?php echo $row["id"]; ?></td>
                                <td class="small"><?php echo formatDateTime($row["opened_at"]); ?><br><span class="text-muted"><?php echo htmlspecialchars($row["opened_name"], ENT_QUOTES, "UTF-8"); ?></span></td>
                                <td class="small"><?php echo formatDateTime($row["closed_at"]); ?><br><span class="text-muted"><?php echo htmlspecialchars($row["closed_name"], ENT_QUOTES, "UTF-8"); ?></span></td>
                                <td class="text-end font-monospace text-nowrap">Rs. <?php echo number_format((float) $row["expected_cash"], 2); ?></td>
                                <td class="text-end font-monospace text-nowrap">Rs. <?php echo number_format((float) $row["counted_cash"], 2); ?></td>
                                <td><?php echo cash_difference_badge(round((float) $row["counted_cash"] - (float) $row["expected_cash"], 2)); ?></td>
                                <td class="pe-3 text-end"><a href="view.php?id=<?php echo $row["id"]; ?>" class="btn btn-outline-primary btn-sm">View</a></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php render_pagination_bar($pagination); ?>
        <?php } ?>
    </div>
</div>

<?php require_once "../includes/footer.php"; ?>
