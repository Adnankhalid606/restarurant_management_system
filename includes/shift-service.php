<?php
/**
 * Cash shifts. Every payment method classified as Cash is a drawer with its own shifts.
 * Every rupee that enters or leaves a drawer is one row in cash_movements (negative when it leaves).
 * A closed shift never changes; corrections only touch an open one.
 */

const CASH_MOVEMENT_LABELS = [
    "sale" => "Customer payment",
    "refund" => "Customer refund",
    "supplier" => "Supplier",
    "expense" => "Expense",
    "salary" => "Salary",
    "cash_in" => "Cash added",
    "cash_out" => "Cash taken out",
];
const LONG_SHIFT_HOURS = 18;

/** All open shifts with their drawer name. With $lock none of them can be closed until the transaction ends. */
function get_open_shifts(mysqli $conn, bool $lock = false): array
{
    $shifts = mysqli_fetch_all(mysqli_query($conn, "SELECT * FROM cash_shifts WHERE open_slot = 1 ORDER BY id"), MYSQLI_ASSOC);
    if ($lock) {
        // Always in the order of their id, so two requests never wait for each other
        $shifts = array_filter(array_map(fn(array $shift): ?array => lock_open_shift($conn, (int) $shift["id"]), $shifts));
    }
    foreach ($shifts as &$shift) {
        $shift["drawer"] = get_drawer_name($conn, (int) $shift["payment_method_id"]);
    }
    unset($shift);
    usort($shifts, fn(array $a, array $b): int => $a["payment_method_id"] <=> $b["payment_method_id"]);
    return $shifts;
}

/** The open shift of one drawer, or null. */
function get_open_shift(mysqli $conn, int $method_id, bool $lock = false): ?array
{
    $stmt = mysqli_prepare($conn, "SELECT * FROM cash_shifts WHERE open_slot = 1 AND payment_method_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $method_id);
    mysqli_stmt_execute($stmt);
    $shift = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    return $shift && $lock ? lock_open_shift($conn, (int) $shift["id"]) : $shift;
}

/**
 * Lock one shift until the transaction ends; null when it was closed in the meantime.
 * Always by id: a lock on the open_slot index would block the closing of the shift and end in a deadlock.
 */
function lock_open_shift(mysqli $conn, int $shift_id): ?array
{
    $stmt = mysqli_prepare($conn, "SELECT * FROM cash_shifts WHERE id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $shift_id);
    mysqli_stmt_execute($stmt);
    $shift = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $shift && $shift["open_slot"] !== null ? $shift : null;
}

function get_drawer_name(mysqli $conn, int $method_id): string
{
    $stmt = mysqli_prepare($conn, "SELECT name FROM payment_methods WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $method_id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["name"] ?? "this cash drawer";
}

/** Active cash methods without an open shift, with the cash their last shift left in the drawer. */
function get_closed_drawers(mysqli $conn): array
{
    return mysqli_fetch_all(mysqli_query($conn, "SELECT id, name,
            (SELECT cash_left FROM cash_shifts WHERE payment_method_id = payment_methods.id ORDER BY cash_shifts.id DESC LIMIT 1) AS cash_left
        FROM payment_methods
        WHERE classification = 'Cash' AND status = 'active'
        AND id NOT IN (SELECT payment_method_id FROM cash_shifts WHERE open_slot = 1)
        ORDER BY id"), MYSQLI_ASSOC);
}

/** Added to a payment method in a list when it is cash and its shift is not open. */
function drawer_hint(mysqli $conn, array $method): string
{
    static $open = null;
    $open ??= array_map("intval", array_column(get_open_shifts($conn), "payment_method_id"));
    return $method["classification"] === "Cash" && !in_array((int) $method["id"], $open, true) ? " - shift not open" : "";
}

/** Cash that should be in the drawer: opening cash plus everything that came in minus everything that went out. */
function get_expected_cash(mysqli $conn, array $shift, bool $lock = false): float
{
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(amount), 0) AS total FROM cash_movements WHERE shift_id = ?" . ($lock ? " FOR UPDATE" : ""));
    mysqli_stmt_bind_param($stmt, "i", $shift["id"]);
    mysqli_stmt_execute($stmt);
    return round((float) $shift["opening_cash"] + (float) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["total"], 2);
}

function insert_cash_movement(mysqli $conn, int $shift_id, string $type, float $amount, ?int $reference_id, string $note): void
{
    $user_id = (int) ($_SESSION["user_id"] ?? 0) ?: null;
    $note = mb_substr($note, 0, 255);
    $stmt = mysqli_prepare($conn, "INSERT INTO cash_movements (shift_id, type, amount, reference_id, note, created_by) VALUES (?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "isdisi", $shift_id, $type, $amount, $reference_id, $note, $user_id);
    mysqli_stmt_execute($stmt);
}

/**
 * Put cash into a drawer, or take it out with a negative amount. Call inside the transaction of the payment itself.
 * Throws a RuntimeException when the drawer has no open shift or does not hold enough cash.
 */
function record_cash_movement(mysqli $conn, int $method_id, string $type, float $amount, ?int $reference_id = null, string $note = ""): void
{
    $shift = get_open_shift($conn, $method_id, true);
    if (!$shift) {
        throw new RuntimeException("No cash shift is open for " . get_drawer_name($conn, $method_id) . ". Open it under Cash Shift first, or choose another payment method.");
    }
    if ($amount < 0) {
        $expected = get_expected_cash($conn, $shift, true);
        if (round($expected + $amount, 2) < 0) {
            throw new RuntimeException(get_drawer_name($conn, $method_id) . " does not hold enough cash for this"
                . (($_SESSION["role"] ?? "") === "admin" ? ": it should have Rs. " . number_format($expected, 2) . "." : "."));
        }
    }
    insert_cash_movement($conn, (int) $shift["id"], $type, $amount, $reference_id, $note);
}

/** Net cash of one bill, expense or salary per shift: [shift id => amount]. Shifts where it adds up to zero are left out. */
function get_reference_cash(mysqli $conn, array $types, int $reference_id): array
{
    $marks = implode(", ", array_fill(0, count($types), "?"));
    $stmt = mysqli_prepare($conn, "SELECT shift_id, SUM(amount) AS total FROM cash_movements
        WHERE type IN ($marks) AND reference_id = ? GROUP BY shift_id HAVING total <> 0");
    mysqli_stmt_bind_param($stmt, str_repeat("s", count($types)) . "i", ...[...$types, $reference_id]);
    mysqli_stmt_execute($stmt);
    return array_map("floatval", array_column(mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC), "total", "shift_id"));
}

/**
 * A cash payment was entered by mistake. Only the part entered during the drawer's open shift is taken off again;
 * an earlier shift was already counted without that cash.
 *
 * @return float Amount taken off the open shift
 */
function reverse_cash_payment(mysqli $conn, int $method_id, int $bill_id, float $amount, string $note): float
{
    $shift = get_open_shift($conn, $method_id, true);
    if (!$shift) {
        return 0.0;
    }
    $counted = min($amount, max(0.0, get_reference_cash($conn, ["sale", "refund"], $bill_id)[$shift["id"]] ?? 0.0));
    if ($counted > 0) {
        insert_cash_movement($conn, (int) $shift["id"], "sale", -$counted, $bill_id, $note);
    }
    return $counted;
}

/**
 * Make the drawers match an expense or salary that was added, changed or deleted.
 * $method_id is the drawer it was paid from (0 = none). Records of a closed shift stay as they were counted.
 */
function set_counter_payment(mysqli $conn, string $type, int $reference_id, int $method_id, float $amount, string $note): void
{
    $drawers = array_column(get_open_shifts($conn, true), "payment_method_id", "id");
    $cash = get_reference_cash($conn, [$type], $reference_id);
    if (array_diff_key($cash, $drawers)) {
        return;
    }
    foreach ($cash as $shift_id => $total) {
        if ((int) $drawers[$shift_id] !== $method_id) {
            insert_cash_movement($conn, $shift_id, $type, -$total, $reference_id, $note);
        }
    }
    if ($method_id > 0) {
        $shift_id = array_search($method_id, array_map("intval", $drawers), true);
        $change = round(-$amount - ($cash[$shift_id] ?? 0.0), 2);
        if ($change != 0) {
            record_cash_movement($conn, $method_id, $type, $change, $reference_id, $note);
        }
    }
}

/** Drawer chosen in render_counter_select(); 0 when the money did not come from a drawer. */
function posted_counter(): int
{
    return is_string($_POST["counter_id"] ?? null) ? max(0, (int) $_POST["counter_id"]) : 0;
}

/** Amount typed by the user in whole paisa steps, or null when it is not a valid amount. */
function posted_cash(string $key): ?float
{
    $raw = $_POST[$key] ?? "";
    $raw = is_string($raw) ? trim($raw) : "";
    return preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw) ? round((float) $raw, 2) : null;
}

/** Drawer list for expenses, salaries and purchases, which have no payment method of their own. */
function render_counter_select(mysqli $conn, int $selected, string $label = "Paid from the cash counter"): void
{
    $shifts = get_open_shifts($conn);
    ?>
    <label class="form-label pos-form-label" for="counterId"><?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?></label>
    <select class="form-select pos-form-control" id="counterId" name="counter_id" <?php echo $shifts ? "" : "disabled"; ?>>
        <option value="0">No, paid another way</option>
        <?php foreach ($shifts as $shift) { ?>
            <option value="<?php echo $shift["payment_method_id"]; ?>" <?php echo $selected === (int) $shift["payment_method_id"] ? "selected" : ""; ?>><?php echo htmlspecialchars($shift["drawer"], ENT_QUOTES, "UTF-8"); ?></option>
        <?php } ?>
    </select>
    <div class="form-text text-muted small"><?php echo $shifts ? "Choose the drawer the money was taken from, so its shift still adds up." : "No cash shift is open, so nothing can be taken from a counter now."; ?></div>
    <?php
}

function cash_difference_badge(float $difference): string
{
    if ($difference == 0) {
        return '<span class="badge bg-success-subtle text-success border border-success-subtle">Exact</span>';
    }
    $class = $difference < 0 ? "danger" : "warning";
    return '<span class="badge bg-' . $class . '-subtle text-' . $class . ' border border-' . $class . '-subtle">Rs. '
        . number_format(abs($difference), 2) . ($difference < 0 ? " short" : " extra") . "</span>";
}
