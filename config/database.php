<?php
date_default_timezone_set('Asia/Karachi');

require_once __DIR__ . '/../includes/error-handler.php';

$host = "localhost";
$username = "root";
$password = "";
$database = "restaurant_pos";

// Optional own database user; created by database/create-db-user.php and never committed to git
if (is_file(__DIR__ . "/database.local.php") && !defined("DB_USE_ADMIN")) {
    require __DIR__ . "/database.local.php";
}

$conn = mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    throw new RuntimeException("Database connection failed: " . mysqli_connect_error());
}

mysqli_set_charset($conn, "utf8mb4");
mysqli_query($conn, "SET time_zone = '+05:00'");
// Strict mode: reject invalid dates and out-of-range amounts instead of silently changing them
mysqli_query($conn, "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
