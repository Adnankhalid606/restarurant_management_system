<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/pagination.php";
require_once "../includes/shift-service.php";

requireRole(["admin", "waiter"]);

$user_id = (int) $_SESSION["user_id"];
$is_admin = $_SESSION["role"] === "admin";

$open_shifts = get_open_shifts($conn);
foreach ($open_shifts as &$open_shift) {
    $open_shift["can_manage"] = $is_admin || (int) $open_shift["opened_by"] === $user_id;
    $stmt = mysqli_prepare($conn, "SELECT name FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $open_shift["opened_by"]);
    mysqli_stmt_execute($stmt);
    $open_shift["opened_name"] = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["name"];
}
unset($open_shift);
$managed_shifts = array_filter($open_shifts, fn(array $shift): bool => $shift["can_manage"]);
$closed_drawers = get_closed_drawers($conn);

// Waiters see only the shifts they opened or closed themselves
$where = "WHERE closed_at IS NOT NULL" . ($is_admin ? "" : " AND (opened_by = $user_id OR closed_by = $user_id)");
$total = (int) mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM cash_shifts $where"))["total"];
$pg = get_pagination_params();
$pagination = finalize_pagination($total, $pg["page"], $pg["per_page"]);
$stmt = mysqli_prepare($conn, "SELECT cash_shifts.*, opener.name AS opened_name, closer.name AS closed_name, payment_methods.name AS drawer
    FROM cash_shifts
    JOIN payment_methods ON payment_methods.id = cash_shifts.payment_method_id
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
        <p class="page-header-subtitle">Open each cash drawer with a known amount, count it at the end, and see at once if cash is missing</p>
    </div>
</div>

<div class="row g-4 mb-4">
    <?php foreach ($open_shifts as $shift) { ?>
        <div class="col-12 col-lg-6">
            <div class="pos-card h-100">
                <div class="pos-card-header d-flex justify-content-between align-items-center">
                    <span class="pos-card-title text-break"><i class="bi bi-cash-stack text-primary me-2"></i><?php echo htmlspecialchars($shift["drawer"], ENT_QUOTES, "UTF-8"); ?></span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Shift #<?php echo $shift["id"]; ?> open</span>
                </div>
                <div class="pos-card-body p-4">
                    <dl class="row mb-3">
                        <dt class="col-6 fw-normal text-muted">Opened by</dt>
                        <dd class="col-6 text-end"><?php echo htmlspecialchars($shift["opened_name"], ENT_QUOTES, "UTF-8"); ?></dd>
                        <dt class="col-6 fw-normal text-muted">Opened</dt>
                        <dd class="col-6 text-end"><?php echo formatDateTime($shift["opened_at"]); ?></dd>
                        <?php if ($shift["can_manage"]) { ?>
                            <dt class="col-6 fw-normal text-muted">Opening cash</dt>
                            <dd class="col-6 text-end font-monospace">Rs. <?php echo number_format((float) $shift["opening_cash"], 2); ?></dd>
                        <?php } ?>
                        <?php if ($is_admin) { ?>
                            <dt class="col-6">Should be in the drawer</dt>
                            <dd class="col-6 text-end font-monospace fw-bold">Rs. <?php echo number_format(get_expected_cash($conn, $shift), 2); ?></dd>
                        <?php } ?>
                    </dl>
                    <?php if ($shift["can_manage"]) { ?>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="close.php?id=<?php echo $shift["id"]; ?>" class="btn btn-primary">Count and Close</a>
                            <?php if ($is_admin) { ?>
                                <a href="view.php?id=<?php echo $shift["id"]; ?>" class="btn btn-outline-secondary">View Details</a>
                            <?php } ?>
                        </div>
                        <?php if (!$is_admin) { ?>
                            <p class="form-text text-muted mt-3 mb-0">The expected amount is shown after you have counted the cash.</p>
                        <?php } ?>
                    <?php } else { ?>
                        <p class="text-muted small mb-0">Cash payments taken with this drawer are added to this shift. It is closed by an admin or by the person who opened it.</p>
                    <?php } ?>
                </div>
            </div>
        </div>
    <?php } ?>

    <?php if ($closed_drawers) { ?>
        <div class="col-12 col-lg-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-unlock text-primary me-2"></i>Open a Shift</span>
                </div>
                <div class="pos-card-body p-4">
                    <form method="POST" action="action.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="open">
                        <label for="openDrawer" class="form-label pos-form-label">Cash drawer <span class="text-danger">*</span></label>
                        <select class="form-select pos-form-control mb-3" id="openDrawer" name="method_id" required>
                            <?php foreach ($closed_drawers as $drawer) { ?>
                                <option value="<?php echo $drawer["id"]; ?>" data-left="<?php echo $drawer["cash_left"] ?? ""; ?>"><?php echo htmlspecialchars($drawer["name"], ENT_QUOTES, "UTF-8"); ?></option>
                            <?php } ?>
                        </select>
                        <label for="openingCash" class="form-label pos-form-label">Cash in this drawer now <span class="text-danger">*</span></label>
                        <div class="input-group mb-1">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" class="form-control pos-form-control font-monospace" id="openingCash" name="opening_cash" min="0" max="99999999.99" step="0.01" value="<?php echo $closed_drawers[0]["cash_left"] ?? "0.00"; ?>" required>
                        </div>
                        <p class="form-text text-muted mb-3">Count it before you open. <span id="lastLeft"></span></p>
                        <label for="openingNote" class="form-label pos-form-label">Note</label>
                        <input type="text" class="form-control pos-form-control mb-3" id="openingNote" name="note" maxlength="255">
                        <button type="submit" class="btn btn-primary">Open Shift</button>
                    </form>
                </div>
            </div>
        </div>
    <?php } elseif (!$open_shifts) { ?>
        <div class="col-12">
            <div class="alert alert-warning mb-0" role="status">There is no active payment method classified as Cash, so there is no drawer to open.<?php echo $is_admin ? ' Add one under <a href="../payment-methods/index.php">Payment Methods</a>.' : " Please ask an admin to add one."; ?></div>
        </div>
    <?php } ?>

    <?php if ($managed_shifts) { ?>
        <div class="col-12 col-lg-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-arrow-left-right text-primary me-2"></i>Add, Take Out or Move Cash</span>
                </div>
                <div class="pos-card-body p-4">
                    <form method="POST" action="action.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="move">
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6">
                                <label for="moveDrawer" class="form-label pos-form-label">Cash drawer <span class="text-danger">*</span></label>
                                <select class="form-select pos-form-control" id="moveDrawer" name="method_id" required>
                                    <?php foreach ($managed_shifts as $shift) { ?>
                                        <option value="<?php echo $shift["payment_method_id"]; ?>"><?php echo htmlspecialchars($shift["drawer"], ENT_QUOTES, "UTF-8"); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="moveType" class="form-label pos-form-label">What happened <span class="text-danger">*</span></label>
                                <select class="form-select pos-form-control" id="moveType" name="type" required>
                                    <option value="cash_out">Cash taken out</option>
                                    <option value="cash_in">Cash added</option>
                                    <?php if (count($managed_shifts) > 1) { ?>
                                        <option value="transfer">Moved to another drawer</option>
                                    <?php } ?>
                                </select>
                            </div>
                            <?php if (count($managed_shifts) > 1) { ?>
                                <div class="col-12 col-sm-6 d-none" id="moveToBox">
                                    <label for="moveTo" class="form-label pos-form-label">Moved to <span class="text-danger">*</span></label>
                                    <select class="form-select pos-form-control" id="moveTo" name="to_id" disabled required>
                                        <?php foreach ($managed_shifts as $shift) { ?>
                                            <option value="<?php echo $shift["payment_method_id"]; ?>"><?php echo htmlspecialchars($shift["drawer"], ENT_QUOTES, "UTF-8"); ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                            <?php } ?>
                            <div class="col-12 col-sm-6">
                                <label for="moveAmount" class="form-label pos-form-label">Amount (Rs.) <span class="text-danger">*</span></label>
                                <input type="number" class="form-control pos-form-control font-monospace" id="moveAmount" name="amount" min="0.01" max="99999999.99" step="0.01" required>
                            </div>
                            <div class="col-12">
                                <label for="moveReason" class="form-label pos-form-label">Reason <span class="text-danger">*</span></label>
                                <input type="text" class="form-control pos-form-control" id="moveReason" name="reason" minlength="3" maxlength="200" placeholder="e.g. Given to owner, change brought from bank" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-outline-primary">Save</button>
                        <p class="form-text text-muted mt-3 mb-0">Customer payments, supplier payments, expenses and salaries are added by themselves. Do not enter them here again.</p>
                    </form>
                </div>
            </div>
        </div>
    <?php } ?>
</div>

<script>
(function () {
    const openDrawer = document.getElementById('openDrawer');
    if (openDrawer) {
        // Suggest what the last shift of this drawer left behind
        const showLast = function () {
            const left = openDrawer.selectedOptions[0].dataset.left;
            document.getElementById('openingCash').value = left || '0.00';
            document.getElementById('lastLeft').textContent = left ? 'The last shift of this drawer left Rs. ' + Number(left).toLocaleString('en-US', { minimumFractionDigits: 2 }) + '.' : '';
        };
        openDrawer.addEventListener('change', showLast);
        showLast();
    }

    const moveTo = document.getElementById('moveTo');
    if (moveTo) {
        const from = document.getElementById('moveDrawer');
        const type = document.getElementById('moveType');
        const showTarget = function () {
            const moving = type.value === 'transfer';
            document.getElementById('moveToBox').classList.toggle('d-none', !moving);
            moveTo.disabled = !moving;
            Array.from(moveTo.options).forEach(function (option) { option.disabled = option.hidden = option.value === from.value; });
            if (moveTo.value === from.value || moveTo.selectedIndex < 0) {
                moveTo.value = Array.from(moveTo.options).find(function (option) { return !option.disabled; }).value;
            }
        };
        from.addEventListener('change', showTarget);
        type.addEventListener('change', showTarget);
        showTarget();
    }
})();
</script>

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
                            <th>Drawer</th>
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
                                <td class="small text-break"><?php echo htmlspecialchars($row["drawer"], ENT_QUOTES, "UTF-8"); ?></td>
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
