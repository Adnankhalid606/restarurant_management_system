<?php
/**
 * Failed sign-in limits, counted per account + device address and per device address.
 */
const LOGIN_MAX_FAILURES_PER_ACCOUNT = 5;
const LOGIN_MAX_FAILURES_PER_IP = 20;
const LOGIN_LOCK_MINUTES = 15;

function login_is_blocked(mysqli $conn, string $login_name, string $ip): bool
{
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(login_name = ?), 0) AS account_failures, COUNT(*) AS ip_failures
        FROM login_attempts
        WHERE ip_address = ? AND attempted_at > NOW() - INTERVAL " . LOGIN_LOCK_MINUTES . " MINUTE");
    mysqli_stmt_bind_param($stmt, "ss", $login_name, $ip);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    return (int) $row["account_failures"] >= LOGIN_MAX_FAILURES_PER_ACCOUNT
        || (int) $row["ip_failures"] >= LOGIN_MAX_FAILURES_PER_IP;
}

function login_record_failure(mysqli $conn, string $login_name, string $ip): void
{
    mysqli_query($conn, "DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY");
    $stmt = mysqli_prepare($conn, "INSERT INTO login_attempts (login_name, ip_address, attempted_at) VALUES (?, ?, NOW())");
    mysqli_stmt_bind_param($stmt, "ss", $login_name, $ip);
    mysqli_stmt_execute($stmt);
}

function login_clear_failures(mysqli $conn, string $login_name, string $ip): void
{
    $stmt = mysqli_prepare($conn, "DELETE FROM login_attempts WHERE login_name = ? AND ip_address = ?");
    mysqli_stmt_bind_param($stmt, "ss", $login_name, $ip);
    mysqli_stmt_execute($stmt);
}
