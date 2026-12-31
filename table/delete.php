<?php

require_once "../config/database.php";
require_once "../includes/role.php";

requireRole(["admin"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method Not Allowed");
}

if (!verify_csrf_token()) {
    http_response_code(403);
    exit("CSRF token validation failed");
}

$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

// Check if table exists
$check_stmt = mysqli_prepare($conn, "SELECT id, table_number FROM restaurant_tables WHERE id = ?");
mysqli_stmt_bind_param($check_stmt, "i", $id);
mysqli_stmt_execute($check_stmt);
$deleted = mysqli_fetch_assoc(mysqli_stmt_get_result($check_stmt));
if (!$deleted) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

// Check if table is used by an active order
$sql = "SELECT id
        FROM orders
        WHERE table_id = ?
        AND status IN ('pending', 'preparing', 'ready')
        LIMIT 1";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) > 0) {
    $_SESSION["error"] = "Cannot delete table: This table is currently assigned to an active order.";
    header("Location: index.php");
    exit;
}

// Past orders keep a reference to their table, so a table with order history must be kept
$history_stmt = mysqli_prepare($conn, "SELECT id FROM orders WHERE table_id = ? LIMIT 1");
mysqli_stmt_bind_param($history_stmt, "i", $id);
mysqli_stmt_execute($history_stmt);

if (mysqli_num_rows(mysqli_stmt_get_result($history_stmt)) > 0) {
    $_SESSION["error"] = "Cannot delete table: This table is referenced in existing order history.";
    header("Location: index.php");
    exit;
}

// Reservations are cascade-deleted, so the user must have confirmed the current number of them
$linked_reservations = get_linked_reservation_counts($conn, "table_id")[$id]["total"] ?? 0;
if ($linked_reservations !== (int) ($_POST["confirmed_reservations"] ?? 0)) {
    $_SESSION["error"] = "Table was not deleted: It has $linked_reservations linked reservation(s) that would also be deleted. Please try again and confirm the warning.";
    header("Location: index.php");
    exit;
}

try {
    $sql = "DELETE FROM restaurant_tables WHERE id = ?";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    log_activity($conn, "deleted", "table", $id, "Table #" . $deleted["table_number"]);
    $_SESSION["flash_success"] = "Table was successfully deleted.";
} catch (mysqli_sql_exception $e) {
    $_SESSION["error"] = "Cannot delete table: It is linked to existing records.";
}

header("Location: index.php");
exit;
