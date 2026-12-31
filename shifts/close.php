<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/shift-service.php";

requireRole(["admin", "waiter"]);

$user_id = (int) $_SESSION["user_id"];
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        csrf_failure_response();
    }
    stop_duplicate_submit();
}

mysqli_begin_transaction($conn);
$id = (int) ($_GET["id"] ?? 0);
$stmt = mysqli_prepare($conn, "SELECT * FROM cash_shifts WHERE id = ? AND open_slot = 1 FOR UPDATE");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$shift = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$shift || ($_SESSION["role"] !== "admin" && (int) $shift["opened_by"] !== $user_id)) {
    mysqli_rollback($conn);
    $_SESSION["error"] = $shift ? "Only an admin or the person who opened this shift can close it." : "This cash shift is not open.";
    header("Location: index.php");
    exit;
}

$drawer = get_drawer_name($conn, (int) $shift["payment_method_id"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $counted = posted_cash("counted_cash");
    $left = posted_cash("cash_left");
    $note = is_string($_POST["note"] ?? null) ? mb_substr(trim($_POST["note"]), 0, 255) : "";

    if ($counted === null || $left === null) {
        $error = "Please enter valid amounts for the counted cash and the cash left in the drawer.";
    } elseif ($left > $counted) {
        $error = "The cash left in the drawer cannot be more than the cash you counted.";
    } else {
        $expected = get_expected_cash($conn, $shift, true);
        $stmt = mysqli_prepare($conn, "UPDATE cash_shifts
            SET open_slot = NULL, closed_by = ?, closed_at = NOW(), expected_cash = ?, counted_cash = ?, cash_left = ?, closing_note = ?
            WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "idddsi", $user_id, $expected, $counted, $left, $note, $shift["id"]);
        mysqli_stmt_execute($stmt);
        $difference = round($counted - $expected, 2);
        $result = $difference == 0 ? "exact" : "Rs. " . number_format(abs($difference), 2) . ($difference < 0 ? " short" : " extra");
        log_activity($conn, "closed", "cash shift", (int) $shift["id"], "$drawer, expected Rs. " . number_format($expected, 2) . ", counted Rs. " . number_format($counted, 2) . ", $result");
        mysqli_commit($conn);
        $_SESSION[$difference == 0 ? "flash_success" : "flash_warning"] = "Shift closed. " . ($difference == 0 ? "The cash is exactly right." : "The cash is $result.");
        finish_form("view.php?id=" . $shift["id"]);
    }
}
mysqli_rollback($conn);

$posted = fn(string $key): string => htmlspecialchars(is_string($_POST[$key] ?? null) ? $_POST[$key] : "", ENT_QUOTES, "UTF-8");

$page_title = "Close Cash Shift";
$active_menu = "shifts";
require_once "../includes/header.php";
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Close <?php echo htmlspecialchars($drawer, ENT_QUOTES, "UTF-8"); ?></h2>
        <p class="page-header-subtitle">Shift #<?php echo $id; ?>, opened <?php echo formatDateTime($shift["opened_at"]); ?></p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
        <i class="bi bi-arrow-left"></i>
        <span>Back to Cash Shift</span>
    </a>
</div>

<?php if ($error !== "") { ?>
    <div class="alert alert-danger py-2 px-3 mb-3" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?></div>
<?php } ?>

<form method="POST" data-confirm="Close this shift? The count can only be corrected by an admin afterwards." data-confirm-title="Close shift" data-confirm-btn="Close Shift" data-confirm-variant="primary">
    <?php echo csrf_field(); ?>
    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-calculator text-primary me-2"></i>Count the Notes</span>
                    <span class="text-muted small">Optional</span>
                </div>
                <div class="pos-card-body p-4">
                    <p class="form-text text-muted mt-0">Enter how many notes of each kind there are and the total is filled in for you.</p>
                    <?php foreach ([5000, 1000, 500, 100, 75, 50, 20, 10] as $note_value) { ?>
                        <div class="row g-2 align-items-center mb-2">
                            <label class="col-4 col-form-label py-1 font-monospace" for="note<?php echo $note_value; ?>">Rs. <?php echo number_format($note_value); ?></label>
                            <div class="col-4"><input type="number" class="form-control form-control-sm note-count" id="note<?php echo $note_value; ?>" data-value="<?php echo $note_value; ?>" min="0" step="1" inputmode="numeric"></div>
                            <div class="col-4 text-end font-monospace small text-muted" data-total-for="<?php echo $note_value; ?>">0</div>
                        </div>
                    <?php } ?>
                    <div class="row g-2 align-items-center">
                        <label class="col-4 col-form-label py-1" for="noteCoins">Coins (Rs.)</label>
                        <div class="col-4"><input type="number" class="form-control form-control-sm note-count" id="noteCoins" data-value="1" min="0" step="1" inputmode="numeric"></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-cash-stack text-primary me-2"></i>Result of the Count</span>
                </div>
                <div class="pos-card-body p-4">
                    <label for="countedCash" class="form-label pos-form-label">Cash counted <span class="text-danger">*</span></label>
                    <div class="input-group mb-3">
                        <span class="input-group-text">Rs.</span>
                        <input type="number" class="form-control pos-form-control font-monospace fw-bold" id="countedCash" name="counted_cash" min="0" max="99999999.99" step="0.01" value="<?php echo $posted("counted_cash"); ?>" required>
                    </div>
                    <label for="cashLeft" class="form-label pos-form-label">Cash left in the drawer for the next shift <span class="text-danger">*</span></label>
                    <div class="input-group mb-1">
                        <span class="input-group-text">Rs.</span>
                        <input type="number" class="form-control pos-form-control font-monospace" id="cashLeft" name="cash_left" min="0" max="99999999.99" step="0.01" value="<?php echo $posted("cash_left"); ?>" required>
                    </div>
                    <p class="form-text text-muted mb-3">Handed over: <strong id="handedOver">Rs. 0.00</strong></p>
                    <label for="closingNote" class="form-label pos-form-label">Note</label>
                    <input type="text" class="form-control pos-form-control mb-4" id="closingNote" name="note" maxlength="255" value="<?php echo $posted("note"); ?>">
                    <button type="submit" class="btn btn-primary">Close Shift</button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    const counted = document.getElementById('countedCash');
    const left = document.getElementById('cashLeft');
    const notes = document.querySelectorAll('.note-count');

    function showHandedOver() {
        const amount = Math.max(0, (parseFloat(counted.value) || 0) - (parseFloat(left.value) || 0));
        document.getElementById('handedOver').textContent = 'Rs. ' + amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    notes.forEach(function (input) {
        input.addEventListener('input', function () {
            let total = 0;
            notes.forEach(function (note) {
                const value = (parseInt(note.value, 10) || 0) * Number(note.dataset.value);
                const cell = document.querySelector('[data-total-for="' + note.dataset.value + '"]');
                if (cell) cell.textContent = value.toLocaleString('en-US');
                total += value;
            });
            counted.value = total;
            showHandedOver();
        });
    });
    counted.addEventListener('input', showHandedOver);
    left.addEventListener('input', showHandedOver);
    showHandedOver();
})();
</script>

<?php require_once "../includes/footer.php"; ?>
