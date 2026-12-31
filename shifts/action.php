<?php
/** Opens a shift, records cash added, taken out or moved between drawers by hand, and corrects the count of a closed shift. */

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
$method_id = is_string($_POST["method_id"] ?? null) ? (int) $_POST["method_id"] : 0;
$back = "index.php";

/** Lock the open shift of a drawer that this user may change. */
function get_managed_shift(mysqli $conn, int $method_id): array
{
    $shift = get_open_shift($conn, $method_id, true);
    if (!$shift) {
        throw new RuntimeException("Please choose a cash drawer with an open shift.");
    }
    if ($_SESSION["role"] !== "admin" && (int) $shift["opened_by"] !== (int) $_SESSION["user_id"]) {
        throw new RuntimeException("Only an admin or the person who opened this shift can add or take out cash.");
    }
    return $shift;
}

mysqli_begin_transaction($conn);
try {
    if ($action === "open") {
        $opening = posted_cash("opening_cash");
        if ($opening === null) {
            throw new RuntimeException("Please enter the cash in the drawer as a valid amount (0 if it is empty).");
        }
        // Locked, so the drawer cannot be switched off or reclassified at the same moment
        $stmt = mysqli_prepare($conn, "SELECT name FROM payment_methods WHERE id = ? AND classification = 'Cash' AND status = 'active' FOR UPDATE");
        mysqli_stmt_bind_param($stmt, "i", $method_id);
        mysqli_stmt_execute($stmt);
        $drawer = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["name"] ?? null;
        if ($drawer === null) {
            throw new RuntimeException("Please choose a cash drawer.");
        }
        if (get_open_shift($conn, $method_id)) {
            throw new RuntimeException("A cash shift is already open for $drawer. Close it before opening a new one.");
        }
        $note = is_string($_POST["note"] ?? null) ? mb_substr(trim($_POST["note"]), 0, 255) : "";
        $stmt = mysqli_prepare($conn, "INSERT INTO cash_shifts (payment_method_id, opened_by, opened_at, opening_cash, opening_note) VALUES (?, ?, NOW(), ?, ?)");
        mysqli_stmt_bind_param($stmt, "iids", $method_id, $user_id, $opening, $note);
        mysqli_stmt_execute($stmt);
        log_activity($conn, "opened", "cash shift", (int) mysqli_insert_id($conn), "$drawer, opening cash Rs. " . number_format($opening, 2));
        $done = "Shift of $drawer opened with Rs. " . number_format($opening, 2) . ".";

    } elseif ($action === "move") {
        $type = $_POST["type"] ?? "";
        $amount = posted_cash("amount");
        $reason = posted_reason();
        if (!in_array($type, ["cash_in", "cash_out", "transfer"], true)) {
            throw new RuntimeException("Please choose whether cash was added, taken out or moved.");
        }
        if (!$amount) {
            throw new RuntimeException("Please enter an amount greater than zero.");
        }
        if ($reason === "") {
            throw new RuntimeException("Please enter a reason (at least 3 characters).");
        }
        $rupees = "Rs. " . number_format($amount, 2);
        if ($type === "transfer") {
            $to_id = is_string($_POST["to_id"] ?? null) ? (int) $_POST["to_id"] : 0;
            if ($to_id === $method_id) {
                throw new RuntimeException("Please choose two different drawers.");
            }
            get_open_shifts($conn, true);
            $shift = get_managed_shift($conn, $method_id);
            $to_shift = get_managed_shift($conn, $to_id);
            $drawer = get_drawer_name($conn, $method_id);
            $to_drawer = get_drawer_name($conn, $to_id);
            record_cash_movement($conn, $method_id, "cash_out", -$amount, null, "Moved to $to_drawer: $reason");
            record_cash_movement($conn, $to_id, "cash_in", $amount, null, "Moved from $drawer: $reason");
            log_activity($conn, "cash moved", "cash shift", (int) $shift["id"], "$rupees from $drawer to $to_drawer (shift #{$to_shift["id"]}). Reason: $reason");
            $done = "$rupees moved from $drawer to $to_drawer.";
        } else {
            $shift = get_managed_shift($conn, $method_id);
            $drawer = get_drawer_name($conn, $method_id);
            record_cash_movement($conn, $method_id, $type, $type === "cash_in" ? $amount : -$amount, null, $reason);
            log_activity($conn, $type === "cash_in" ? "cash added" : "cash taken out", "cash shift", (int) $shift["id"], "$drawer, $rupees. Reason: $reason");
            $done = $rupees . ($type === "cash_in" ? " added to $drawer." : " taken out of $drawer.");
        }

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
            throw new RuntimeException("The cash left in the drawer cannot be more than the cash that was counted.");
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
            "Counted Rs. %s to Rs. %s, left in drawer Rs. %s to Rs. %s. Reason: %s",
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
        // Two people opened a shift at the same moment: the database accepts only one per drawer
        if ($action !== "open" || !in_array($e->getCode(), [1062, 1213], true)) {
            throw $e;
        }
        $_SESSION["error"] = "Someone else opened a cash shift at the same moment. Please check the list and try again.";
    } else {
        $_SESSION["error"] = $e->getMessage();
    }
}

header("Location: " . $back);
exit;
