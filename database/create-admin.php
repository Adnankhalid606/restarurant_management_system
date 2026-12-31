<?php
/**
 * Create the first admin account:  C:\xampp\php\php.exe database\create-admin.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

function ask(string $label): string
{
    echo $label . ": ";
    return trim((string) fgets(STDIN));
}

$name = ask("Full name");
$username = strtolower(ask("Username"));
$email = strtolower(ask("Email"));
$password = ask("Password (at least " . MIN_PASSWORD_LENGTH . " characters)");

if (mb_strlen($name) < 2 || !preg_match('/^[a-z0-9_.-]{3,30}$/', $username)
    || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < MIN_PASSWORD_LENGTH) {
    exit("Not created: please check the name, username (3-30 letters/numbers), email and password length.\n");
}

$hash = password_hash($password, PASSWORD_DEFAULT);
try {
    $stmt = mysqli_prepare($conn, "INSERT INTO users (name, username, email, password, role, is_active) VALUES (?, ?, ?, ?, 'admin', 1)");
    mysqli_stmt_bind_param($stmt, "ssss", $name, $username, $email, $hash);
    mysqli_stmt_execute($stmt);
    echo "Admin account '$username' was created.\n";
} catch (mysqli_sql_exception $e) {
    exit("Not created: this username or email already exists.\n");
}
