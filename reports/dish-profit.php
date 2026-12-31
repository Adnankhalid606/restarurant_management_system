<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/report-service.php";

requireRole(["admin"]);
$from = report_date("from", date("Y-m-01"));
$to = report_date("to", date("Y-m-d"));

$dishes = get_dish_profit($conn, $from, $to);
$plates = get_plate_costs($conn);
$sales = round(array_sum(array_column($dishes, "sales")), 2);
$cost = round(array_sum(array_column($dishes, "cost")), 2);
$profit = round($sales - $cost, 2);
$margin = $sales > 0 ? $profit / $sales * 100 : null;

$money = fn(float $amount): string => ($amount < 0 ? "&minus; " : "") . "Rs. " . number_format(abs($amount), 2);
$percent = fn(?float $value): string => $value === null ? "&mdash;" : ($value < 0 ? "&minus;" : "") . number_format(abs($value), 1) . "%";

$page_title = "Dish Profit Report";
$active_menu = "reports";

require_once "../includes/header.php";
?>

<!-- Print-Only Report Header -->
<div class="d-none d-print-block mb-4">
    <div class="d-flex justify-content-between align-items-center border-bottom pb-2">
        <h3 class="mb-0 fw-bold">Dish Profit Report</h3>
        <div class="text-end">
            <div class="fw-semibold">Period: <?php echo formatDate($from); ?> to <?php echo formatDate($to); ?></div>
            <small class="text-muted">Printed on <?php echo formatDateTime('now'); ?></small>
        </div>
    </div>
</div>

<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Dish Profit Report</h2>
        <p class="page-header-subtitle">What each dish earned after the cost of its ingredients</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Reports Hub</span>
        </a>
        <button type="button" class="btn btn-outline-dark btn-sm d-inline-flex align-items-center gap-1" onclick="window.print()">
            <i class="bi bi-printer"></i>
            <span>Print Report</span>
        </button>
    </div>
</div>

<!-- Date Filter Form Card -->
<div class="pos-card mb-4 d-print-none">
    <div class="pos-card-body p-3">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-12 col-sm-4 col-md-3">
                <label for="from" class="form-label pos-form-label mb-1">
                    <i class="bi bi-calendar-event me-1 text-muted"></i>From Date:
                </label>
                <input
                    type="date"
                    id="from"
                    name="from"
                    class="form-control pos-form-control"
                    value="<?php echo htmlspecialchars($from); ?>"
                    required>
            </div>

            <div class="col-12 col-sm-4 col-md-3">
                <label for="to" class="form-label pos-form-label mb-1">
                    <i class="bi bi-calendar-event me-1 text-muted"></i>To Date:
                </label>
                <input
                    type="date"
                    id="to"
                    name="to"
                    class="form-control pos-form-control"
                    value="<?php echo htmlspecialchars($to); ?>"
                    required>
            </div>

            <div class="col-12 col-sm-4 col-md-auto">
                <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1">
                    <i class="bi bi-filter"></i>
                    <span>Generate Report</span>
                </button>
            </div>

            <div class="col-12 col-md text-md-end text-muted small">
                Active Period: <strong><?php echo formatDate($from); ?></strong> &mdash; <strong><?php echo formatDate($to); ?></strong>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="pos-card p-3">
            <span class="text-muted small d-block">Net sales</span>
            <span class="fs-5 fw-bold font-monospace text-nowrap "><?php echo $money($sales); ?></span>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="pos-card p-3">
            <span class="text-muted small d-block">Ingredient cost</span>
            <span class="fs-5 fw-bold font-monospace text-nowrap "><?php echo $money($cost); ?></span>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="pos-card p-3">
            <span class="text-muted small d-block">Dish profit</span>
            <span class="fs-5 fw-bold font-monospace text-nowrap <?php echo $profit < 0 ? "text-danger" : "text-success"; ?>"><?php echo $money($profit); ?></span>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="pos-card p-3">
            <span class="text-muted small d-block">Margin</span>
            <span class="fs-5 fw-bold font-monospace text-nowrap "><?php echo $percent($margin); ?></span>
        </div>
    </div>
</div>

<div class="pos-card mb-4">
    <div class="pos-card-header">
        <span class="pos-card-title"><i class="bi bi-trophy text-primary me-2"></i>Profit by Dish in This Period</span>
    </div>
    <div class="pos-card-body p-0">
        <?php if (!$dishes) { ?>
            <div class="text-center py-5">
                <h5 class="fw-semibold text-dark">No completed orders in this period</h5>
                <p class="text-muted small mb-0">Choose other dates to see dish profit.</p>
            </div>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">Dish</th>
                            <th class="text-end">Sold</th>
                            <th class="text-end">Net Sales</th>
                            <th class="text-end">Ingredient Cost</th>
                            <th class="text-end">Profit</th>
                            <th class="text-end pe-3">Margin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dishes as $dish) { ?>
                            <tr>
                                <td class="ps-3">
                                    <span class="fw-semibold"><?php echo htmlspecialchars($dish["name"], ENT_QUOTES, "UTF-8"); ?></span>
                                    <span class="text-muted small d-block"><?php echo htmlspecialchars($dish["category"] ?? "", ENT_QUOTES, "UTF-8"); ?></span>
                                    <?php if ($dish["uncosted"] > 0) { ?>
                                        <span class="text-danger small d-block"><?php echo (int) $dish["uncosted"]; ?> sold without a recorded cost, so the real profit is lower</span>
                                    <?php } ?>
                                </td>
                                <td class="text-end font-monospace"><?php echo number_format((int) $dish["sold"]); ?></td>
                                <td class="text-end font-monospace text-nowrap"><?php echo $money($dish["sales"]); ?></td>
                                <td class="text-end font-monospace text-nowrap"><?php echo $money($dish["cost"]); ?></td>
                                <td class="text-end font-monospace text-nowrap fw-bold <?php echo $dish["profit"] < 0 ? "text-danger" : ""; ?>"><?php echo $money($dish["profit"]); ?></td>
                                <td class="text-end font-monospace text-nowrap pe-3"><?php echo $percent($dish["margin"]); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                    <tfoot class="border-top">
                        <tr class="fw-bold">
                            <td class="ps-3">Total</td>
                            <td class="text-end font-monospace"><?php echo number_format(array_sum(array_column($dishes, "sold"))); ?></td>
                            <td class="text-end font-monospace text-nowrap"><?php echo $money($sales); ?></td>
                            <td class="text-end font-monospace text-nowrap"><?php echo $money($cost); ?></td>
                            <td class="text-end font-monospace text-nowrap"><?php echo $money($profit); ?></td>
                            <td class="text-end font-monospace text-nowrap pe-3"><?php echo $percent($margin); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="text-muted small p-3 mb-0">Sales are before tax. Discounts and refunds are divided over the dishes of their order. Expenses, salaries and wasted stock are not taken off here; see Profit &amp; Loss (Accrual) for those.</p>
        <?php } ?>
    </div>
</div>

<div class="pos-card">
    <div class="pos-card-header">
        <span class="pos-card-title"><i class="bi bi-tag text-primary me-2"></i>Menu Prices Today, Lowest Margin First</span>
    </div>
    <div class="pos-card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-3">Dish</th>
                        <th class="text-end">Menu Price</th>
                        <th class="text-end">Cost per Plate</th>
                        <th class="text-end">Profit per Plate</th>
                        <th class="text-end pe-3">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($plates as $plate) { ?>
                        <tr>
                            <td class="ps-3">
                                <a href="<?php echo $plate["recipe_id"] ? "../recipes/view.php?id=" . $plate["recipe_id"] : "../recipes/create.php"; ?>" class="fw-semibold"><?php echo htmlspecialchars($plate["name"], ENT_QUOTES, "UTF-8"); ?></a>
                                <span class="text-muted small d-block"><?php echo htmlspecialchars($plate["category"] ?? "", ENT_QUOTES, "UTF-8"); ?><?php echo $plate["is_available"] ? "" : " (not available now)"; ?></span>
                                <?php if ((int) $plate["ingredients"] === 0) { ?>
                                    <span class="text-danger small d-block">No recipe, so the cost is not known</span>
                                <?php } elseif ((int) $plate["without_cost"] > 0) { ?>
                                    <span class="text-danger small d-block"><?php echo (int) $plate["without_cost"]; ?> of <?php echo (int) $plate["ingredients"]; ?> ingredients have no price yet</span>
                                <?php } ?>
                            </td>
                            <td class="text-end font-monospace text-nowrap"><?php echo $money((float) $plate["price"]); ?></td>
                            <td class="text-end font-monospace text-nowrap"><?php echo $plate["profit"] === null ? "&mdash;" : $money((float) $plate["cost"]); ?></td>
                            <td class="text-end font-monospace text-nowrap fw-bold <?php echo $plate["profit"] < 0 ? "text-danger" : ""; ?>"><?php echo $plate["profit"] === null ? "&mdash;" : $money($plate["profit"]); ?></td>
                            <td class="text-end font-monospace text-nowrap pe-3"><?php echo $percent($plate["margin"]); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <p class="text-muted small p-3 mb-0">Calculated from today's recipes and average ingredient prices, before any discount.</p>
    </div>
</div>

<?php

require_once "../includes/footer.php";

?>
