<?php
/**
 * Money paid to suppliers. A negative amount is money the supplier gave back.
 */

function get_purchase_net_paid(mysqli $conn, int $purchase_id): float
{
    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(amount), 0) AS net_paid FROM purchase_payments WHERE purchase_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $purchase_id);
    mysqli_stmt_execute($stmt);
    return round((float) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["net_paid"], 2);
}

function add_purchase_payment(mysqli $conn, int $purchase_id, float $amount, ?int $method_id, string $notes = ""): void
{
    $user_id = (int) ($_SESSION["user_id"] ?? 0) ?: null;
    $stmt = mysqli_prepare($conn, "INSERT INTO purchase_payments (purchase_id, amount, payment_method_id, payment_date, notes, created_by)
        VALUES (?, ?, ?, NOW(), ?, ?)");
    mysqli_stmt_bind_param($stmt, "idisi", $purchase_id, $amount, $method_id, $notes, $user_id);
    mysqli_stmt_execute($stmt);
}

/** Set unpaid, partial or paid from the actual amounts. Lock the purchase row first. */
function sync_purchase_payment_status(mysqli $conn, int $purchase_id): string
{
    $stmt = mysqli_prepare($conn, "SELECT total_amount FROM purchases WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $purchase_id);
    mysqli_stmt_execute($stmt);
    $total = round((float) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["total_amount"], 2);
    $paid = get_purchase_net_paid($conn, $purchase_id);

    $status = $paid >= $total ? "paid" : ($paid > 0 ? "partial" : "unpaid");
    $stmt = mysqli_prepare($conn, "UPDATE purchases SET payment_status = ?, paid_at = " . ($status === "paid" ? "COALESCE(paid_at, NOW())" : "NULL") . " WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "si", $status, $purchase_id);
    mysqli_stmt_execute($stmt);
    return $status;
}

/**
 * Send goods back to the supplier: stock, average cost and the amount owed all go down.
 *
 * @param array $quantities Quantity to return per purchase_items.id
 * @return float Value of the returned goods
 */
function return_purchase_items(mysqli $conn, int $purchase_id, array $quantities, string $reason): float
{
    $user_id = (int) ($_SESSION["user_id"] ?? 0) ?: null;

    $stmt = mysqli_prepare($conn, "SELECT id FROM purchases WHERE id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $purchase_id);
    mysqli_stmt_execute($stmt);
    if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
        throw new RuntimeException("Purchase not found.");
    }

    $total_returned = 0.0;
    foreach (get_purchase_items_with_returns($conn, $purchase_id) as $item) {
        $raw = $quantities[$item["id"]] ?? "";
        $raw = is_string($raw) ? trim($raw) : "x";
        if ($raw === "" || (is_numeric($raw) && (float) $raw == 0)) {
            continue;
        }
        $name = $item["material_name"];
        if (!preg_match('/^\d+(\.\d{1,3})?$/', $raw)) {
            throw new RuntimeException("$name: please enter a valid quantity with at most 3 decimal places.");
        }
        $check = validateMaterialQuantity($conn, $item["raw_material_id"], $raw, "$name quantity");
        if (!$check["valid"]) {
            throw new RuntimeException($check["error"]);
        }
        $quantity = (float) $check["quantity"];
        $left = round((float) $item["quantity"] - (float) $item["returned_quantity"], 3);
        if ($quantity > $left) {
            throw new RuntimeException("$name: only " . formatQuantityUom($left, 1) . " of this purchase can still be returned.");
        }

        $stmt = mysqli_prepare($conn, "SELECT current_stock, current_unit_cost FROM raw_materials WHERE id = ? FOR UPDATE");
        mysqli_stmt_bind_param($stmt, "i", $item["raw_material_id"]);
        mysqli_stmt_execute($stmt);
        $material = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        $stock = (float) $material["current_stock"];
        if ($quantity > $stock) {
            throw new RuntimeException("$name: only " . formatQuantityUom($stock, 1) . " is in stock, the rest has already been used.");
        }

        $unit_price = (float) $item["unit_price"];
        // The last part takes the remaining value, so rounding never leaves a few paisa behind
        $amount = $quantity >= $left
            ? round((float) $item["subtotal"] - (float) $item["returned_amount"], 2)
            : round($quantity * $unit_price, 2);
        $new_stock = round($stock - $quantity, 3);
        $average = (float) $material["current_unit_cost"];
        $new_value = $stock * $average - $quantity * $unit_price;
        if ($new_stock > 0 && $new_value > 0) {
            $average = round($new_value / $new_stock, 4);
        }

        $stmt = mysqli_prepare($conn, "UPDATE raw_materials SET current_stock = ?, current_unit_cost = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "ddi", $new_stock, $average, $item["raw_material_id"]);
        mysqli_stmt_execute($stmt);

        $notes = mb_substr("Returned to supplier: $reason", 0, 255);
        $stmt = mysqli_prepare($conn, "INSERT INTO inventory_transactions
            (raw_material_id, type, quantity, unit_cost, total_cost, reference_type, reference_id, created_by, notes, adjustment_reason)
            VALUES (?, 'adjustment_out', ?, ?, ?, 'purchase', ?, ?, ?, 'purchase_return')");
        mysqli_stmt_bind_param($stmt, "idddiis", $item["raw_material_id"], $quantity, $unit_price, $amount, $purchase_id, $user_id, $notes);
        mysqli_stmt_execute($stmt);

        $stmt = mysqli_prepare($conn, "INSERT INTO purchase_returns
            (purchase_id, purchase_item_id, quantity, amount, reason, created_by) VALUES (?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, "iiddsi", $purchase_id, $item["id"], $quantity, $amount, $reason, $user_id);
        mysqli_stmt_execute($stmt);

        $total_returned = round($total_returned + $amount, 2);
        $returned_names[] = formatQuantityUom($quantity, 1) . " " . $item["unit_label"] . " $name";
    }

    if (empty($returned_names)) {
        throw new RuntimeException("Please enter a quantity for at least one item.");
    }

    $stmt = mysqli_prepare($conn, "UPDATE purchases SET total_amount = total_amount - ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "di", $total_returned, $purchase_id);
    mysqli_stmt_execute($stmt);
    sync_purchase_payment_status($conn, $purchase_id);
    log_activity($conn, "goods returned", "purchase", $purchase_id,
        implode(", ", $returned_names) . ". Rs. " . number_format($total_returned, 2) . ". Reason: $reason");

    return $total_returned;
}

function get_purchase_items_with_returns(mysqli $conn, int $purchase_id): array
{
    $stmt = mysqli_prepare($conn, "SELECT purchase_items.*, raw_materials.name AS material_name, raw_materials.current_stock,
            COALESCE(uom.symbol, raw_materials.unit) AS unit_label, uom.allow_decimal,
            COALESCE((SELECT SUM(quantity) FROM purchase_returns WHERE purchase_item_id = purchase_items.id), 0) AS returned_quantity,
            COALESCE((SELECT SUM(amount) FROM purchase_returns WHERE purchase_item_id = purchase_items.id), 0) AS returned_amount
        FROM purchase_items
        JOIN raw_materials ON raw_materials.id = purchase_items.raw_material_id
        LEFT JOIN units_of_measure uom ON uom.id = raw_materials.unit_id
        WHERE purchase_items.purchase_id = ?
        ORDER BY purchase_items.raw_material_id");
    mysqli_stmt_bind_param($stmt, "i", $purchase_id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}
