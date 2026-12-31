<?php
/** Reminder on pages where cash is taken: no shift is open, or one was never closed. */
require_once __DIR__ . "/shift-service.php";

if (in_array($_SESSION["role"] ?? "", ["admin", "waiter"], true)) {
    $notice_shifts = get_open_shifts($conn);
    $notice_text = "";
    if (!$notice_shifts && get_closed_drawers($conn)) {
        $notice_text = "No cash shift is open, so cash payments cannot be taken.";
        $notice_button = "Open Shift";
    }
    foreach ($notice_shifts as $notice_shift) {
        if (time() - strtotime($notice_shift["opened_at"]) > LONG_SHIFT_HOURS * 3600) {
            $notice_text = "The shift of " . $notice_shift["drawer"] . " has been open since " . formatDateTime($notice_shift["opened_at"]) . ". Please count the cash and close it.";
            $notice_button = "Go to Cash Shift";
            break;
        }
    }
    if ($notice_text !== "") { ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 mb-4 d-print-none" role="status">
            <i class="bi bi-cash-stack fs-5"></i>
            <div class="flex-grow-1"><?php echo htmlspecialchars($notice_text, ENT_QUOTES, "UTF-8"); ?></div>
            <a href="<?php echo $base_path; ?>shifts/index.php" class="btn btn-sm btn-primary"><?php echo $notice_button; ?></a>
        </div>
    <?php }
}
