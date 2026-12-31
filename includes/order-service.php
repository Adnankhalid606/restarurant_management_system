<?php
/**
 * Shared order rules: item validation, stock availability and invoice adjustments.
 * Call these inside an open transaction.
 */

require_once __DIR__ . '/helpers.php';

const MAX_ITEM_QUANTITY = 999;
const WAITER_MAX_DISCOUNT_PERCENT = 10;

/** READ COMMITTED: once a material is locked, open orders are read as they are now, not from an old snapshot. */
function begin_order_transaction(mysqli $conn): void
{
    mysqli_query($conn, "SET TRANSACTION ISOLATION LEVEL READ COMMITTED");
    mysqli_begin_transaction($conn);
}

/**
 * Validate submitted menu items and price them from the menu.
 *
 * @return array{items: array<int, array>, total: float}
 */
function build_order_items(mysqli $conn, $menu_item_ids, $quantities): array
{
    if (!is_array($menu_item_ids) || !is_array($quantities) || count($menu_item_ids) !== count($quantities)) {
        throw new Exception("Invalid menu item or quantity.");
    }

    $items = [];
    $total = 0.0;
    $stmt = mysqli_prepare($conn, "SELECT id, price FROM menu_items WHERE id = ? AND is_available = 1");

    foreach (array_values($menu_item_ids) as $i => $raw_id) {
        $menu_item_id = (int) $raw_id;
        $quantity = (int) (array_values($quantities)[$i] ?? 0);

        if ($menu_item_id <= 0 || $quantity <= 0) {
            throw new Exception("Invalid menu item or quantity.");
        }
        if ($quantity > MAX_ITEM_QUANTITY) {
            throw new Exception("Quantity per item cannot be more than " . MAX_ITEM_QUANTITY . ".");
        }

        mysqli_stmt_bind_param($stmt, "i", $menu_item_id);
        mysqli_stmt_execute($stmt);
        $menu_item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$menu_item) {
            throw new Exception("Menu item is unavailable.");
        }

        $unit_price = (float) $menu_item["price"];
        $subtotal = round($unit_price * $quantity, 2);
        $total = round($total + $subtotal, 2);
        $items[] = [
            "menu_item_id" => $menu_item_id,
            "quantity" => $quantity,
            "unit_price" => $unit_price,
            "subtotal" => $subtotal
        ];
    }

    if ($total > 99999999.99) {
        throw new Exception("Order total exceeds the maximum permitted limit of 99,999,999.99.");
    }

    return ["items" => $items, "total" => $total];
}

/**
 * Reject the items when stock, minus what open orders still need, cannot cover their recipes.
 * Locks the raw materials, so two orders cannot claim the same stock. Start the transaction with
 * begin_order_transaction(), otherwise orders saved a moment earlier may not be counted.
 */
function assert_stock_available(mysqli $conn, array $items): void
{
    $needed = [];
    $recipe_stmt = mysqli_prepare($conn, "SELECT ri.raw_material_id, ri.quantity
        FROM recipes r JOIN recipe_items ri ON ri.recipe_id = r.id
        WHERE r.menu_item_id = ?");
    foreach ($items as $item) {
        mysqli_stmt_bind_param($recipe_stmt, "i", $item["menu_item_id"]);
        mysqli_stmt_execute($recipe_stmt);
        $res = mysqli_stmt_get_result($recipe_stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $material_id = (int) $row["raw_material_id"];
            $needed[$material_id] = ($needed[$material_id] ?? 0) + (float) $row["quantity"] * $item["quantity"];
        }
    }
    ksort($needed);

    $stock_stmt = mysqli_prepare($conn, "SELECT name, unit, current_stock FROM raw_materials WHERE id = ? FOR UPDATE");
    $reserved_stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(oi.quantity * ri.quantity), 0) AS reserved
        FROM recipe_items ri
        JOIN recipes r ON r.id = ri.recipe_id
        JOIN order_items oi ON oi.menu_item_id = r.menu_item_id
        JOIN orders o ON o.id = oi.order_id
        WHERE ri.raw_material_id = ? AND o.status IN ('pending', 'preparing', 'ready')");

    foreach ($needed as $material_id => $quantity) {
        mysqli_stmt_bind_param($stock_stmt, "i", $material_id);
        mysqli_stmt_execute($stock_stmt);
        $material = mysqli_fetch_assoc(mysqli_stmt_get_result($stock_stmt));

        mysqli_stmt_bind_param($reserved_stmt, "i", $material_id);
        mysqli_stmt_execute($reserved_stmt);
        $reserved = (float) mysqli_fetch_assoc(mysqli_stmt_get_result($reserved_stmt))["reserved"];

        $free = round((float) $material["current_stock"] - $reserved, 3);
        if (round($quantity, 3) > $free) {
            throw new Exception("Not enough stock of " . $material["name"] . ": this needs " . round($quantity, 3)
                . " " . $material["unit"] . " but only " . max(0, $free) . " " . $material["unit"]
                . " is free (stock needed by open orders is already set aside).");
        }
    }
}

function insert_order_items(mysqli $conn, int $order_id, array $items, bool $added_later = false): void
{
    $stmt = mysqli_prepare($conn, "INSERT INTO order_items (order_id, menu_item_id, quantity, unit_price, subtotal, added_at)
        VALUES (?, ?, ?, ?, ?, " . ($added_later ? "NOW()" : "NULL") . ")");
    foreach ($items as $item) {
        mysqli_stmt_bind_param($stmt, "iiidd", $order_id, $item["menu_item_id"], $item["quantity"], $item["unit_price"], $item["subtotal"]);
        mysqli_stmt_execute($stmt);
    }
}

/**
 * Divide the ingredient cost of a completed order over its dishes and keep it on the order lines.
 * Each ingredient goes to the dishes whose recipe uses it. One that is in no recipe of the order any more
 * (possible for older orders) is divided by sales value. The lines always add up to the cost of the order.
 */
function save_dish_costs(mysqli $conn, int $order_id): void
{
    $stmt = mysqli_prepare($conn, "SELECT order_items.id, order_items.subtotal, recipe_items.raw_material_id,
            order_items.quantity * recipe_items.quantity AS used
        FROM order_items
        LEFT JOIN recipes ON recipes.menu_item_id = order_items.menu_item_id
        LEFT JOIN recipe_items ON recipe_items.recipe_id = recipes.id
        WHERE order_items.order_id = ?
        ORDER BY order_items.id");
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
    $sales = $used = [];
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $row) {
        $sales[$row["id"]] = (float) $row["subtotal"];
        if ($row["raw_material_id"] !== null) {
            $used[$row["raw_material_id"]][$row["id"]] = ($used[$row["raw_material_id"]][$row["id"]] ?? 0) + (float) $row["used"];
        }
    }
    if (array_sum($sales) <= 0) {
        $sales = array_fill_keys(array_keys($sales), 1);
    }

    $stmt = mysqli_prepare($conn, "SELECT raw_material_id, SUM(total_cost) AS cost FROM inventory_transactions
        WHERE type = 'consumption' AND reference_type = 'order' AND reference_id = ? GROUP BY raw_material_id");
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
    $costs = array_fill_keys(array_keys($sales), 0.0);
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $material) {
        $weights = $used[$material["raw_material_id"]] ?? $sales;
        $cost = (float) $material["cost"];
        $done = $weight_done = 0.0;
        foreach ($weights as $item_id => $weight) {
            // Rounded on the running total, so no paisa is lost
            $weight_done += $weight;
            $until = round($cost * $weight_done / array_sum($weights), 2);
            $costs[$item_id] += $until - $done;
            $done = $until;
        }
    }

    $stmt = mysqli_prepare($conn, "UPDATE order_items SET ingredient_cost = ? WHERE id = ?");
    foreach ($costs as $item_id => $cost) {
        $cost = round($cost, 2);
        mysqli_stmt_bind_param($stmt, "di", $cost, $item_id);
        mysqli_stmt_execute($stmt);
    }
}

/** Money kept for an invoice: payments minus refunds (refunds are stored as negative payments). */
function get_bill_net_paid(mysqli $conn, int $bill_id): float
{
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(amount), 0) AS net_paid FROM invoice_payments WHERE bill_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $bill_id);
    mysqli_stmt_execute($stmt);
    return round((float) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["net_paid"], 2);
}

/** After a refund or write-off the invoice amount is final: no new discount, tax or items. */
function bill_amount_is_final(mysqli $conn, int $bill_id): bool
{
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM invoice_adjustments WHERE bill_id = ? AND type IN ('refund', 'void') LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $bill_id);
    mysqli_stmt_execute($stmt);
    return mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;
}

/**
 * Keep who changed the invoice amount, how much and why.
 *
 * @param float $net_amount The part of a refund or write-off that lowers sales (amount without its tax)
 */
function log_bill_adjustment(mysqli $conn, int $bill_id, string $type, float $amount, string $reason, float $net_amount = 0.0): void
{
    $user_id = (int) ($_SESSION["user_id"] ?? 0) ?: null;
    $stmt = mysqli_prepare($conn, "INSERT INTO invoice_adjustments (bill_id, type, amount, net_amount, reason, created_by) VALUES (?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "isddsi", $bill_id, $type, $amount, $net_amount, $reason, $user_id);
    mysqli_stmt_execute($stmt);
}

/**
 * Lower an invoice total (refund or write-off). Tax drops in proportion and the rest is
 * booked as discount. Pass the returned amount to log_bill_adjustment(), so reports count
 * the change on the day it was made and the day of the sale keeps its figures.
 *
 * @param array $bill Needs id, subtotal, tax and total_amount
 * @return float How much sales go down (without tax)
 */
function reduce_bill_total(mysqli $conn, array $bill, float $new_total): float
{
    $old_total = (float) $bill["total_amount"];
    $new_total = round(max(0, $new_total), 2);
    $tax = $old_total > 0 ? round((float) $bill["tax"] * $new_total / $old_total, 2) : 0.0;
    $discount = round((float) $bill["subtotal"] + $tax - $new_total, 2);
    $bill_id = (int) $bill["id"];

    $stmt = mysqli_prepare($conn, "UPDATE bills SET discount = ?, tax_type = 'manual', tax_input = ?, tax = ?, total_amount = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "ddddi", $discount, $tax, $tax, $new_total, $bill_id);
    mysqli_stmt_execute($stmt);

    return round(($old_total - (float) $bill["tax"]) - ($new_total - $tax), 2);
}

/**
 * Free the table of a finished order, unless another open order, or a newer order
 * that still has to be paid, is using it.
 */
function release_order_table(mysqli $conn, int $order_id): void
{
    $stmt = mysqli_prepare($conn, "UPDATE restaurant_tables
        JOIN orders finished ON finished.id = ? AND finished.table_id = restaurant_tables.id
        SET restaurant_tables.status = 'available'
        WHERE restaurant_tables.status = 'occupied'
        AND NOT EXISTS (
            SELECT 1 FROM orders other
            WHERE other.table_id = restaurant_tables.id AND other.id <> finished.id
            AND (other.status IN ('pending', 'preparing', 'ready')
                OR (other.status = 'completed' AND other.payment_status = 'unpaid' AND other.id > finished.id))
        )");
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
}

/** Set the paid/unpaid status of an invoice and its order from the actual amounts. */
function sync_bill_payment_status(mysqli $conn, int $bill_id, int $order_id): bool
{
    $stmt = mysqli_prepare($conn, "SELECT total_amount FROM bills WHERE id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $bill_id);
    mysqli_stmt_execute($stmt);
    $total = round((float) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["total_amount"], 2);

    $is_paid = get_bill_net_paid($conn, $bill_id) >= $total;
    $status = $is_paid ? "paid" : "unpaid";

    $stmt = mysqli_prepare($conn, "UPDATE bills SET payment_status = ?, paid_at = " . ($is_paid ? "COALESCE(paid_at, NOW())" : "NULL") . " WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "si", $status, $bill_id);
    mysqli_stmt_execute($stmt);

    $stmt = mysqli_prepare($conn, "UPDATE orders SET payment_status = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "si", $status, $order_id);
    mysqli_stmt_execute($stmt);

    // Guests keep the table until the bill is settled
    $stmt = mysqli_prepare($conn, "SELECT status FROM orders WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);
    if ($is_paid && mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["status"] === "completed") {
        release_order_table($conn, $order_id);
    }

    return $is_paid;
}
