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
