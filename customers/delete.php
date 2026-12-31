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

// Check if customer exists
$cust_stmt = mysqli_prepare($conn, "SELECT id, name FROM customers WHERE id = ?");
mysqli_stmt_bind_param($cust_stmt, "i", $id);
mysqli_stmt_execute($cust_stmt);
$deleted = mysqli_fetch_assoc(mysqli_stmt_get_result($cust_stmt));
if (!$deleted) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

// Check if customer has existing orders
$sql = "SELECT id
        FROM orders
        WHERE customer_id = ?
        LIMIT 1";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) > 0) {
    $_SESSION["error"] = "Cannot delete customer: This customer has existing orders.";
    header("Location: index.php");
    exit;
}

// Reservations are cascade-deleted, so the user must have confirmed the current number of them
$linked_reservations = get_linked_reservation_counts($conn, "customer_id")[$id]["total"] ?? 0;
if ($linked_reservations !== (int) ($_POST["confirmed_reservations"] ?? 0)) {
    $_SESSION["error"] = "Customer was not deleted: It has $linked_reservations linked reservation(s) that would also be deleted. Please try again and confirm the warning.";
    header("Location: index.php");
    exit;
}

$sql = "DELETE FROM customers WHERE id = ?";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
log_activity($conn, "deleted", "customer", $id, $deleted["name"]);
$_SESSION["flash_success"] = "Customer was successfully deleted.";
header("Location: index.php");
exit;