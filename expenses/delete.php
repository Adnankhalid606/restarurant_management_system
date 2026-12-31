<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/shift-service.php";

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

$reason = posted_reason();
if ($reason === "") {
    $_SESSION["error"] = "Please enter a reason for deleting this expense.";
    header("Location: index.php");
    exit;
}

mysqli_begin_transaction($conn);
$check_stmt = mysqli_prepare($conn, "SELECT * FROM expenses WHERE id = ? FOR UPDATE");
mysqli_stmt_bind_param($check_stmt, "i", $id);
mysqli_stmt_execute($check_stmt);
$expense = mysqli_fetch_assoc(mysqli_stmt_get_result($check_stmt));
if (!$expense) {
    mysqli_rollback($conn);
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$sql = "DELETE
        FROM expenses
        WHERE id = ?";

$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id
);

mysqli_stmt_execute($stmt);
set_counter_payment($conn, "expense", $id, 0, 0.0, $expense["expense_head"] . " (deleted)");
log_activity($conn, "deleted", "expense", $id, $expense["expense_head"] . ", Rs. " . number_format((float) $expense["amount"], 2)
    . ", " . $expense["expense_date"] . ". Reason: " . $reason);
mysqli_commit($conn);

$_SESSION["flash_success"] = "Operating expense record was successfully deleted.";
header("Location: index.php");
exit;