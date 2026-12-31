<?php
/**
 * Lock the employee and check that this month (or day) has not been recorded already.
 * Call inside a transaction, so two people cannot record the same salary at the same moment.
 *
 * @return string Error message, or an empty string when there is no earlier record
 */
function salary_duplicate_error(mysqli $conn, int $user_id, string $type, string $date, int $own_id = 0): string
{
    $stmt = mysqli_prepare($conn, "SELECT name FROM users WHERE id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $name = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["name"] ?? "This employee";

    $from = $type === "monthly" ? date("Y-m-01", strtotime($date)) : $date;
    $to = $type === "monthly" ? date("Y-m-t", strtotime($date)) : $date;
    $stmt = mysqli_prepare($conn, "SELECT id, amount FROM salaries
        WHERE user_id = ? AND salary_type = ? AND salary_date BETWEEN ? AND ? AND id <> ?
        ORDER BY id LIMIT 1");
    mysqli_stmt_bind_param($stmt, "isssi", $user_id, $type, $from, $to, $own_id);
    mysqli_stmt_execute($stmt);
    $earlier = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$earlier) {
        return "";
    }

    $period = $type === "monthly" ? date("F Y", strtotime($date)) : date("d M Y", strtotime($date));
    return "$name already has a $type salary for $period (#SAL-" . str_pad((string) $earlier["id"], 3, "0", STR_PAD_LEFT)
        . ", Rs. " . number_format((float) $earlier["amount"], 2) . "). If this is an extra payment such as an advance or bonus, tick \"Extra payment\" and save again.";
}
