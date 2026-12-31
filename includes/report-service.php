<?php
/**
 * Sales and purchase figures for the reports and the dashboard.
 * A sale counts on the day its order was completed. A refund, write-off or supplier return
 * counts on the day it was made, so figures of earlier days never change afterwards.
 */

/** Everything refunded or written off per invoice; added back to show the original sale. */
const BILL_REDUCTIONS_SQL = "(SELECT bill_id, SUM(net_amount) AS net_amount, SUM(amount) AS amount
    FROM invoice_adjustments WHERE type IN ('refund', 'void') GROUP BY bill_id)";

/** Refunds and write-offs of completed orders; made before completion they count with the sale. */
const REDUCTIONS_IN_PERIOD_SQL = "FROM invoice_adjustments
    JOIN bills ON bills.id = invoice_adjustments.bill_id
    JOIN orders ON orders.id = bills.order_id
    WHERE invoice_adjustments.type IN ('refund', 'void') AND orders.status = 'completed'
    AND GREATEST(invoice_adjustments.created_at, orders.completed_at) >= ?
    AND GREATEST(invoice_adjustments.created_at, orders.completed_at) < DATE_ADD(?, INTERVAL 1 DAY)";

/** @return array<string, float> */
function get_sales_summary(mysqli $conn, string $from, string $to): array
{
    $stmt = mysqli_prepare($conn, "SELECT
            COUNT(orders.id) AS orders_count,
            COUNT(bills.id) AS billed_count,
            COALESCE(SUM(bills.subtotal), 0) AS gross_sales,
            COALESCE(SUM(bills.discount - COALESCE(reductions.net_amount, 0)), 0) AS discounts,
            COALESCE(SUM(IF(bills.id IS NULL, orders.total_amount, 0)), 0) AS unbilled_sales,
            COALESCE(SUM(bills.tax + COALESCE(reductions.amount - reductions.net_amount, 0)), 0) AS tax
        FROM orders
        LEFT JOIN bills ON bills.order_id = orders.id
        LEFT JOIN " . BILL_REDUCTIONS_SQL . " reductions ON reductions.bill_id = bills.id
        WHERE orders.status = 'completed'
        AND orders.completed_at >= ? AND orders.completed_at < DATE_ADD(?, INTERVAL 1 DAY)");
    mysqli_stmt_bind_param($stmt, "ss", $from, $to);
    mysqli_stmt_execute($stmt);
    $summary = array_map('floatval', mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)));

    $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(invoice_adjustments.net_amount), 0) AS refunds,
        COALESCE(SUM(invoice_adjustments.amount - invoice_adjustments.net_amount), 0) AS refunded_tax " . REDUCTIONS_IN_PERIOD_SQL);
    mysqli_stmt_bind_param($stmt, "ss", $from, $to);
    mysqli_stmt_execute($stmt);
    $summary += array_map('floatval', mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)));

    $summary["sales_before_refunds"] = round($summary["gross_sales"] - $summary["discounts"] + $summary["unbilled_sales"], 2);
    $summary["net_sales"] = round($summary["sales_before_refunds"] - $summary["refunds"], 2);
    $summary["net_tax"] = round($summary["tax"] - $summary["refunded_tax"], 2);
    return $summary;
}

/** @return array{purchased: float, returned: float} */
function get_purchase_summary(mysqli $conn, string $from, string $to): array
{
    $stmt = mysqli_prepare($conn, "SELECT
        (SELECT COALESCE(SUM(purchases.total_amount), 0) FROM purchases WHERE purchase_date BETWEEN ? AND ?)
        + (SELECT COALESCE(SUM(purchase_returns.amount), 0) FROM purchase_returns
            JOIN purchases ON purchases.id = purchase_returns.purchase_id WHERE purchase_date BETWEEN ? AND ?) AS purchased,
        (SELECT COALESCE(SUM(amount), 0) FROM purchase_returns
            WHERE created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)) AS returned");
    mysqli_stmt_bind_param($stmt, "ssssss", $from, $to, $from, $to, $from, $to);
    mysqli_stmt_execute($stmt);
    return array_map('floatval', mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)));
}

/**
 * Sales, ingredient cost and profit per dish. The discount and refunds of an order are divided over its dishes
 * by their price, so the dishes add up to the net sales and ingredient cost of the other reports.
 *
 * @return array<int, array> Best profit first
 */
function get_dish_profit(mysqli $conn, string $from, string $to): array
{
    $order_totals = "(SELECT order_id, SUM(subtotal) AS subtotal FROM order_items GROUP BY order_id)";
    $stmt = mysqli_prepare($conn, "SELECT menu_items.name, menu_items.category, SUM(sold) AS sold, SUM(sales) AS sales,
            SUM(cost) AS cost, SUM(uncosted) AS uncosted
        FROM (
            SELECT order_items.menu_item_id, order_items.quantity AS sold,
                COALESCE(order_items.subtotal * COALESCE(bills.subtotal - bills.discount + COALESCE(reductions.net_amount, 0), orders.total_amount)
                    / NULLIF(totals.subtotal, 0), 0) AS sales,
                COALESCE(order_items.ingredient_cost, 0) AS cost,
                IF(COALESCE(order_items.ingredient_cost, 0) = 0, order_items.quantity, 0) AS uncosted
            FROM orders
            JOIN order_items ON order_items.order_id = orders.id
            JOIN $order_totals totals ON totals.order_id = orders.id
            LEFT JOIN bills ON bills.order_id = orders.id
            LEFT JOIN " . BILL_REDUCTIONS_SQL . " reductions ON reductions.bill_id = bills.id
            WHERE orders.status = 'completed'
            AND orders.completed_at >= ? AND orders.completed_at < DATE_ADD(?, INTERVAL 1 DAY)
            UNION ALL
            SELECT order_items.menu_item_id, 0, COALESCE(-order_items.subtotal * refunds.net_amount / NULLIF(totals.subtotal, 0), 0), 0, 0
            FROM (SELECT bills.order_id, SUM(invoice_adjustments.net_amount) AS net_amount " . REDUCTIONS_IN_PERIOD_SQL . " GROUP BY bills.order_id) refunds
            JOIN order_items ON order_items.order_id = refunds.order_id
            JOIN $order_totals totals ON totals.order_id = refunds.order_id
        ) dish_lines
        JOIN menu_items ON menu_items.id = dish_lines.menu_item_id
        GROUP BY menu_items.id
        ORDER BY menu_items.id");
    mysqli_stmt_bind_param($stmt, "ssss", $from, $to, $from, $to);
    mysqli_stmt_execute($stmt);
    $dishes = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

    $exact = $rounded = 0.0;
    foreach ($dishes as &$dish) {
        // Rounded on the running total, so the rows add up to the total shown below them
        $exact += (float) $dish["sales"];
        $dish["sales"] = round(round($exact, 2) - $rounded, 2);
        $rounded = round($exact, 2);
        $dish["cost"] = (float) $dish["cost"];
        $dish["profit"] = round($dish["sales"] - $dish["cost"], 2);
        $dish["margin"] = $dish["sales"] > 0 ? $dish["profit"] / $dish["sales"] * 100 : null;
    }
    unset($dish);
    usort($dishes, fn(array $a, array $b): int => $b["profit"] <=> $a["profit"]);
    return $dishes;
}

/**
 * What one plate of every menu item costs with today's recipe and ingredient prices.
 *
 * @return array<int, array> Items whose cost is not known first, then the lowest margin first
 */
function get_plate_costs(mysqli $conn): array
{
    $items = mysqli_fetch_all(mysqli_query($conn, "SELECT menu_items.id, menu_items.name, menu_items.category, menu_items.price,
            menu_items.is_available, recipes.id AS recipe_id,
            COUNT(recipe_items.id) AS ingredients,
            COALESCE(SUM(raw_materials.current_unit_cost <= 0), 0) AS without_cost,
            ROUND(SUM(recipe_items.quantity * raw_materials.current_unit_cost), 2) AS cost
        FROM menu_items
        LEFT JOIN recipes ON recipes.menu_item_id = menu_items.id
        LEFT JOIN recipe_items ON recipe_items.recipe_id = recipes.id
        LEFT JOIN raw_materials ON raw_materials.id = recipe_items.raw_material_id
        GROUP BY menu_items.id
        ORDER BY menu_items.name"), MYSQLI_ASSOC);
    foreach ($items as &$item) {
        $known = (int) $item["ingredients"] > 0 && (int) $item["without_cost"] === 0;
        $item["profit"] = $known ? round($item["price"] - $item["cost"], 2) : null;
        $item["margin"] = $known && $item["price"] > 0 ? $item["profit"] / $item["price"] * 100 : null;
    }
    unset($item);
    usort($items, fn(array $a, array $b): int => [$a["profit"] !== null, $a["margin"]] <=> [$b["profit"] !== null, $b["margin"]]);
    return $items;
}
