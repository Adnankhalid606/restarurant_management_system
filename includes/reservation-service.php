<?php
/**
 * Shared booking rules. A booking whose end time is not after its start time ends on the next day.
 */

const MAX_OVERNIGHT_BOOKING_HOURS = 12;
const BOOKING_NOTICE_MINUTES = 60;

/** SQL for the moment a booking ends, next day included. */
const RESERVATION_ENDS_AT_SQL = "TIMESTAMP(DATE_ADD(reservation_date, INTERVAL (reservation_end_time <= reservation_time) DAY), reservation_end_time)";

function reservation_ends_next_day(array $reservation): bool
{
    return strtotime($reservation["reservation_end_time"]) <= strtotime($reservation["reservation_time"]);
}

/**
 * Open bookings that are running now or start within BOOKING_NOTICE_MINUTES, earliest first.
 *
 * @return array<int, array> Rows with table_id, table_number, customer_id, customer_name, starts_at and ends_at
 */
function get_upcoming_bookings(mysqli $conn): array
{
    $now = date("Y-m-d H:i:s");
    $soon = date("Y-m-d H:i:s", strtotime("+" . BOOKING_NOTICE_MINUTES . " minutes"));
    $stmt = mysqli_prepare($conn, "SELECT reservations.table_id, reservations.customer_id, restaurant_tables.table_number,
            customers.name AS customer_name, TIMESTAMP(reservation_date, reservation_time) AS starts_at, " . RESERVATION_ENDS_AT_SQL . " AS ends_at
        FROM reservations
        JOIN customers ON customers.id = reservations.customer_id
        JOIN restaurant_tables ON restaurant_tables.id = reservations.table_id
        WHERE reservations.status IN ('pending', 'confirmed')
        AND TIMESTAMP(reservation_date, reservation_time) <= ?
        AND " . RESERVATION_ENDS_AT_SQL . " > ?
        ORDER BY starts_at");
    mysqli_stmt_bind_param($stmt, "ss", $soon, $now);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}

/** @return array<int, string> Text for the table list, for example " - booked 08:00 PM, Ali" */
function get_table_booking_labels(mysqli $conn): array
{
    $labels = [];
    foreach (get_upcoming_bookings($conn) as $booking) {
        $labels[$booking["table_id"]] ??= " - booked " . formatTime($booking["starts_at"]) . ", " . $booking["customer_name"];
    }
    return $labels;
}

/**
 * Check the bookings of a table before guests are seated there. The guest who booked it is always welcome.
 *
 * @return string Notice about a booking that starts soon, or an empty string
 * @throws RuntimeException When the table is booked right now for someone else
 */
function check_table_bookings(mysqli $conn, int $table_id, ?int $customer_id): string
{
    $notice = "";
    foreach (get_upcoming_bookings($conn) as $booking) {
        if ((int) $booking["table_id"] !== $table_id || (int) $booking["customer_id"] === $customer_id) {
            continue;
        }
        $name = $booking["customer_name"];
        if (strtotime($booking["starts_at"]) <= time()) {
            throw new RuntimeException("Table " . $booking["table_number"] . " is booked for $name until " . formatTime($booking["ends_at"])
                . ". If this is their order, select $name as the customer. If they did not come, cancel the booking first.");
        }
        $notice = $notice ?: "Table " . $booking["table_number"] . " is booked for $name from " . formatTime($booking["starts_at"]) . " today, so it must be free by then.";
    }
    return $notice;
}

/**
 * Check and save a booking from the submitted form.
 *
 * @param array|null $existing The current row when editing, null for a new booking
 * @return string Error message, or an empty string when it was saved
 */
function save_reservation(mysqli $conn, ?array $existing): string
{
    $customer_id = (int) ($_POST["customer_id"] ?? 0);
    $table_id = (int) ($_POST["table_id"] ?? 0);
    $date = trim((string) ($_POST["reservation_date"] ?? ""));
    $start = trim((string) ($_POST["reservation_time"] ?? ""));
    $end = trim((string) ($_POST["reservation_end_time"] ?? ""));
    $guests = (int) ($_POST["guests"] ?? 0);
    $status = trim((string) ($_POST["status"] ?? "pending"));
    $is_closed = in_array($status, ["completed", "cancelled"], true);

    if ($customer_id <= 0) {
        return "Please select a valid customer.";
    }
    if ($table_id <= 0) {
        return "Please select a valid table.";
    }
    if (!is_valid_date($date)) {
        return "Please enter a valid reservation date.";
    }
    if (!is_valid_time($start) || !is_valid_time($end)) {
        return "Please provide valid start and end times.";
    }
    if ($guests <= 0) {
        return "Number of guests must be at least 1.";
    }
    if (!in_array($status, ["pending", "confirmed", "completed", "cancelled"], true)) {
        return "Invalid reservation status.";
    }

    // An existing booking keeps its own date, so past bookings can still be completed or cancelled
    if ($date < date("Y-m-d") && ($existing === null || $date !== $existing["reservation_date"])) {
        return "Reservation date cannot be in the past.";
    }

    $starts_at = strtotime("$date $start");
    $ends_at = strtotime("$date $end");
    if ($ends_at === $starts_at) {
        return "Start and end time cannot be the same.";
    }
    if ($ends_at < $starts_at) {
        $ends_at = strtotime("+1 day", $ends_at);
        if ($ends_at - $starts_at > MAX_OVERNIGHT_BOOKING_HOURS * 3600) {
            return "End time must be after start time. A booking past midnight can be at most " . MAX_OVERNIGHT_BOOKING_HOURS . " hours long.";
        }
    }

    mysqli_begin_transaction($conn);
    try {
        // Bookings for one table are checked one at a time, so two people cannot take the same slot
        $stmt = mysqli_prepare($conn, "SELECT capacity FROM restaurant_tables WHERE id = ? FOR UPDATE");
        mysqli_stmt_bind_param($stmt, "i", $table_id);
        mysqli_stmt_execute($stmt);
        $table = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$table) {
            throw new RuntimeException("Selected table no longer exists. Please choose another table.");
        }

        $stmt = mysqli_prepare($conn, "SELECT id FROM customers WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $customer_id);
        mysqli_stmt_execute($stmt);
        if (mysqli_num_rows(mysqli_stmt_get_result($stmt)) === 0) {
            throw new RuntimeException("Selected customer no longer exists. Please choose another customer.");
        }

        if (!$is_closed) {
            if ($guests > (int) $table["capacity"]) {
                throw new RuntimeException("Number of guests is greater than table capacity.");
            }

            $own_id = (int) ($existing["id"] ?? 0);
            $new_start = date("Y-m-d H:i:s", $starts_at);
            $new_end = date("Y-m-d H:i:s", $ends_at);
            $stmt = mysqli_prepare($conn, "SELECT id FROM reservations
                WHERE table_id = ? AND id <> ? AND status IN ('pending', 'confirmed')
                AND TIMESTAMP(reservation_date, reservation_time) < ?
                AND " . RESERVATION_ENDS_AT_SQL . " > ?
                LIMIT 1");
            mysqli_stmt_bind_param($stmt, "iiss", $table_id, $own_id, $new_end, $new_start);
            mysqli_stmt_execute($stmt);
            if (mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0) {
                throw new RuntimeException("This table is already reserved during this time.");
            }
        }

        if ($existing === null) {
            $stmt = mysqli_prepare($conn, "INSERT INTO reservations
                (customer_id, table_id, reservation_date, reservation_time, reservation_end_time, guests, status)
                VALUES (?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "iisssis", $customer_id, $table_id, $date, $start, $end, $guests, $status);
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE reservations
                SET customer_id = ?, table_id = ?, reservation_date = ?, reservation_time = ?, reservation_end_time = ?, guests = ?, status = ?
                WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "iisssisi", $customer_id, $table_id, $date, $start, $end, $guests, $status, $existing["id"]);
        }
        mysqli_stmt_execute($stmt);
        if ($existing !== null && $status === "cancelled" && $existing["status"] !== "cancelled") {
            log_activity($conn, "cancelled", "reservation", (int) $existing["id"], "Booked for $date " . substr($start, 0, 5));
        }
        mysqli_commit($conn);
        return "";
    } catch (mysqli_sql_exception $e) {
        mysqli_rollback($conn);
        throw $e;
    } catch (RuntimeException $e) {
        mysqli_rollback($conn);
        return $e->getMessage();
    }
}
