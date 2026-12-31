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

$salary_id = (int) ($_POST["id"] ?? 0);
if ($salary_id <= 0) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

// Check salary and payment status
$sql = "
    SELECT id, payment_status, amount
    FROM salaries
    WHERE id = ?
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $salary_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$salary = mysqli_fetch_assoc($result);

if (!$salary) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

if ($salary["payment_status"] === "paid") {
    $_SESSION["error"] = "Cannot delete a settled/paid salary record. Financial audit records are locked.";
    header("Location: index.php");
    exit;
}

// Delete salary
$sql = "
    DELETE FROM salaries
    WHERE id = ? AND payment_status = 'unpaid'
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $salary_id);
mysqli_stmt_execute($stmt);
if (mysqli_stmt_affected_rows($stmt) !== 1) {
    $_SESSION["error"] = "This salary was paid or removed in the meantime, so it was not deleted.";
    header("Location: index.php");
    exit;
}
log_activity($conn, "deleted", "salary", $salary_id, "Unpaid, Rs. " . number_format((float) $salary["amount"], 2));

$_SESSION["flash_success"] = "Salary record was successfully deleted.";
header("Location: index.php");
exit;