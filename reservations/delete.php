<?php

require_once "../config/database.php";
require_once "../includes/role.php";

requireRole(["admin"]);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    echo "Method Not Allowed. Deletion requires a POST request.";
    exit;
}

if (!verify_csrf_token()) {
    csrf_failure_response();
}

$id = (int) ($_POST["id"] ?? 0);
if ($id <= 0) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$check_stmt = mysqli_prepare($conn, "SELECT id, reservation_date, reservation_time, status FROM reservations WHERE id = ?");
mysqli_stmt_bind_param($check_stmt, "i", $id);
mysqli_stmt_execute($check_stmt);
$deleted = mysqli_fetch_assoc(mysqli_stmt_get_result($check_stmt));
if (!$deleted) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$sql = "DELETE
        FROM reservations
        WHERE id = ?";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
log_activity($conn, "deleted", "reservation", $id, $deleted["reservation_date"] . " " . substr($deleted["reservation_time"], 0, 5) . ", " . $deleted["status"]);
$_SESSION["flash_success"] = "Table reservation was successfully removed.";
header("Location: index.php");
exit;