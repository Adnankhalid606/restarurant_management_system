<?php
/** Opens a shift, records cash added or taken out by hand, and corrects the count of a closed shift. */

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/shift-service.php";

requireRole(["admin", "waiter"]);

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

$user_id = (int) $_SESSION["user_id"];
$is_admin = $_SESSION["role"] === "admin";
$action = $_POST["action"] ?? "";
$back = "index.php";

mysqli_begin_transaction($conn);
try {
    if ($action === "open") {
        $opening = posted_cash("opening_cash");
        if ($opening === null) {
            throw new RuntimeException("Please enter the cash in the counter as a valid amount (0 if it is empty).");
        }
        if (get_open_shift($conn)) {
            throw new RuntimeException("A cash shift is already open. Close it before opening a new one.");
        }
        $note = is_string($_POST["note"] ?? null) ? mb_substr(trim($_POST["note"]), 0, 255) : "";
        $stmt = mysqli_prepare($conn, "INSERT INTO cash_shifts (opened_by, opened_at, opening_cash, opening_note) VALUES (?, NOW(), ?, ?)");
        mysqli_stmt_bind_param($stmt, "ids", $user_id, $opening, $note);
        mysqli_stmt_execute($stmt);
        log_activity($conn, "opened", "cash shift", (int) mysqli_insert_id($conn), "Opening cash Rs. " . number_format($opening, 2));
        $done = "Cash shift opened with Rs. " . number_format($opening, 2) . ".";

    } elseif ($action === "move") {
        $type = $_POST["type"] ?? "";
        $amount = posted_cash("amount");
        $reason = posted_reason();
        if (!in_array($type, ["cash_in", "cash_out"], true)) {
            throw new RuntimeException("Please choose whether cash was added or taken out.");
        }
        if (!$amount) {
            throw new RuntimeException("Please enter an amount greater than zero.");
        }
        if ($reason === "") {
            throw new RuntimeException("Please enter a reason (at least 3 characters).");
        }
        $shift = get_open_shift($conn, true);
        if ($shift && !$is_admin && (int) $shift["opened_by"] !== $user_id) {
            throw new RuntimeException("Only an admin or the person who opened this shift can add or take out cash.");
        }
        record_cash_movement($conn, $type, $type === "cash_in" ? $amount : -$amount, null, $reason);
        log_activity($conn, $type === "cash_in" ? "cash added" : "cash taken out", "cash shift", (int) $shift["id"], "Rs. " . number_format($amount, 2) . ". Reason: $reason");
        $done = "Rs. " . number_format($amount, 2) . ($type === "cash_in" ? " added to" : " taken out of") . " the cash counter.";

    } elseif ($action === "recount") {
        if (!$is_admin) {
            throw new RuntimeException("Only an admin can correct a closed shift.");
        }
        $id = (int) ($_POST["id"] ?? 0);
        $back = "view.php?id=$id";
        $counted = posted_cash("counted_cash");
        $left = posted_cash("cash_left");
        $reason = posted_reason();
        if ($counted === null || $left === null) {
            throw new RuntimeException("Please enter valid amounts.");
        }
        if ($left > $counted) {
            throw new RuntimeException("The cash left in the counter cannot be more than the cash that was counted.");
        }
        if ($reason === "") {
            throw new RuntimeException("Please enter a reason (at least 3 characters).");
        }
        $stmt = mysqli_prepare($conn, "SELECT * FROM cash_shifts WHERE id = ? FOR UPDATE");
        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        $shift = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$shift || $shift["closed_at"] === null) {
            $back = "index.php";
            throw new RuntimeException("Only a closed shift can be corrected.");
        }
        $stmt = mysqli_prepare($conn, "UPDATE cash_shifts SET counted_cash = ?, cash_left = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ddi", $counted, $left, $id);
        mysqli_stmt_execute($stmt);
        log_activity($conn, "count corrected", "cash shift", $id, sprintf(
            "Counted Rs. %s to Rs. %s, left in counter Rs. %s to Rs. %s. Reason: %s",
            number_format((float) $shift["counted_cash"], 2), number_format($counted, 2),
            number_format((float) $shift["cash_left"], 2), number_format($left, 2), $reason
        ));
        $done = "The count of this shift was corrected.";

    } else {
        throw new RuntimeException("Please choose what you want to do.");
    }

    mysqli_commit($conn);
    $_SESSION["flash_success"] = $done;
    finish_form($back);
} catch (RuntimeException $e) {
    mysqli_rollback($conn);
    if ($e instanceof mysqli_sql_exception) {
        // Two people opened a shift at the same moment: the database accepts only one
        if ($action !== "open" || !in_array($e->getCode(), [1062, 1213], true)) {
            throw $e;
        }
        $_SESSION["error"] = "A cash shift is already open. Close it before opening a new one.";
    } else {
        $_SESSION["error"] = $e->getMessage();
    }
}

header("Location: " . $back);
exit;
