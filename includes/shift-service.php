<?php
/**
 * Cash counter shifts. Every rupee that enters or leaves the counter is one row in cash_movements
 * (negative when it leaves). A closed shift never changes; corrections only touch the open one.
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

/** The open shift, or null. With $lock the shift cannot be closed until the transaction ends. */
function get_open_shift(mysqli $conn, bool $lock = false): ?array
{
    return mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM cash_shifts WHERE open_slot = 1" . ($lock ? " FOR UPDATE" : ""))) ?: null;
}

/** Cash that should be in the counter: opening cash plus everything that came in minus everything that went out. */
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
 * Put cash into the counter, or take it out with a negative amount. Call inside the transaction of the payment itself.
 * Throws a RuntimeException when no shift is open or the counter does not hold enough cash.
 */
function record_cash_movement(mysqli $conn, string $type, float $amount, ?int $reference_id = null, string $note = ""): void
{
    $shift = get_open_shift($conn, true);
    if (!$shift) {
        throw new RuntimeException("No cash shift is open. Open one under Cash Shift first, or use a payment method that is not cash.");
    }
    if ($amount < 0) {
        $expected = get_expected_cash($conn, $shift, true);
        if (round($expected + $amount, 2) < 0) {
            throw new RuntimeException("The cash counter does not hold enough cash for this"
                . (($_SESSION["role"] ?? "") === "admin" ? ": it should have Rs. " . number_format($expected, 2) . "." : "."));
        }
    }
    insert_cash_movement($conn, (int) $shift["id"], $type, $amount, $reference_id, $note);
}

/** Net cash of one bill, expense or salary, split into the open shift and all closed shifts. */
function get_reference_cash(mysqli $conn, array $types, int $reference_id, ?array $open_shift): array
{
    $marks = implode(", ", array_fill(0, count($types), "?"));
    $open_id = (int) ($open_shift["id"] ?? 0);
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(IF(shift_id = ?, amount, 0)), 0) AS open_cash, COALESCE(SUM(IF(shift_id = ?, 0, amount)), 0) AS closed_cash
        FROM cash_movements WHERE type IN ($marks) AND reference_id = ?");
    mysqli_stmt_bind_param($stmt, "ii" . str_repeat("s", count($types)) . "i", ...[$open_id, $open_id, ...$types, $reference_id]);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return ["open" => round((float) $row["open_cash"], 2), "closed" => round((float) $row["closed_cash"], 2)];
}

/**
 * A cash payment was entered by mistake. Only the part entered during the open shift is taken off again;
 * an earlier shift was already counted without that cash.
 *
 * @return float Amount taken off the open shift
 */
function reverse_cash_payment(mysqli $conn, int $bill_id, float $amount, string $note): float
{
    $shift = get_open_shift($conn, true);
    if (!$shift) {
        return 0.0;
    }
    $counted = min($amount, max(0.0, get_reference_cash($conn, ["sale", "refund"], $bill_id, $shift)["open"]));
    if ($counted > 0) {
        insert_cash_movement($conn, (int) $shift["id"], "sale", -$counted, $bill_id, $note);
    }
    return $counted;
}

/**
 * Make the counter match an expense or salary that was added, changed or deleted.
 * $amount is what was paid from the counter (0 = nothing). Records of a closed shift stay as they were counted.
 */
function set_counter_payment(mysqli $conn, string $type, int $reference_id, float $amount, string $note): void
{
    $shift = get_open_shift($conn, true);
    $cash = get_reference_cash($conn, [$type], $reference_id, $shift);
    $change = round(-$amount - $cash["open"], 2);
    if ($cash["closed"] == 0 && $change != 0) {
        record_cash_movement($conn, $type, $change, $reference_id, $note);
    }
}

/** Amount typed by the user in whole paisa steps, or null when it is not a valid amount. */
function posted_cash(string $key): ?float
{
    $raw = $_POST[$key] ?? "";
    $raw = is_string($raw) ? trim($raw) : "";
    return preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw) ? round((float) $raw, 2) : null;
}

/** Tick box for expenses, salaries and purchases, which have no payment method of their own. */
function render_counter_checkbox(mysqli $conn, bool $checked, string $label = "Paid from the cash counter"): void
{
    $is_open = get_open_shift($conn) !== null;
    ?>
    <div class="form-check">
        <input type="checkbox" class="form-check-input" id="fromCounter" name="from_counter" value="1" <?php echo $checked && $is_open ? "checked" : ""; ?> <?php echo $is_open ? "" : "disabled"; ?>>
        <label class="form-check-label small" for="fromCounter"><?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?></label>
        <div class="form-text text-muted small"><?php echo $is_open ? "Tick this when the money was taken out of the counter, so the shift still adds up." : "No cash shift is open, so nothing can be taken from the counter now."; ?></div>
    </div>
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
