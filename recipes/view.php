<?php

require_once "../config/database.php";
require_once "../includes/role.php";

requireRole(["admin", "kitchen"]);

$id = (int) ($_GET["id"] ?? 0);
if ($id <= 0) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}


$sql = "SELECT
            recipes.id,
            menu_items.name AS menu_item_name,
            menu_items.price,
            recipes.created_at

        FROM recipes

        JOIN menu_items
            ON recipes.menu_item_id = menu_items.id

        WHERE recipes.id = ?";

$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$recipe = mysqli_fetch_assoc($result);


if (!$recipe) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}


$sql = "SELECT
            recipe_items.quantity,
            raw_materials.name AS material_name,
            raw_materials.unit,
            raw_materials.current_unit_cost AS rate,
            uom.symbol AS uom_symbol,
            uom.allow_decimal

        FROM recipe_items

        JOIN raw_materials
            ON recipe_items.raw_material_id = raw_materials.id

        LEFT JOIN units_of_measure uom
            ON raw_materials.unit_id = uom.id

        WHERE recipe_items.recipe_id = ?
        ORDER BY recipe_items.id";

$stmt = mysqli_prepare($conn, $sql);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id
);

mysqli_stmt_execute($stmt);

$items = mysqli_stmt_get_result($stmt);

$ingredient_list = mysqli_fetch_all($items, MYSQLI_ASSOC);

// Cost and profit of 1 serving at today's rates, for admins only
$is_admin = ($_SESSION["role"] ?? "") === "admin";
$price = (float) $recipe["price"];
$cost = 0.0;
$without_rate = 0;
foreach ($ingredient_list as $item) {
    $cost += $item["quantity"] * $item["rate"];
    $without_rate += $item["rate"] > 0 ? 0 : 1;
}
$cost = round($cost, 2);
$profit = $ingredient_list && $without_rate === 0 ? round($price - $cost, 2) : null;

$page_title = "Recipe #" . $recipe["id"] . " - " . $recipe["menu_item_name"];
$active_menu = "recipes";

require_once "../includes/header.php";
?>

<?php require "../includes/flash-messages.php"; ?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title"><?php echo htmlspecialchars($recipe["menu_item_name"], ENT_QUOTES, "UTF-8"); ?></h2>
        <p class="page-header-subtitle">Recipe for 1 serving</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Recipes</span>
        </a>
        <button type="button" class="btn btn-outline-dark btn-sm d-inline-flex align-items-center gap-1" onclick="window.print()">
            <i class="bi bi-printer"></i>
            <span>Print</span>
        </button>
        <?php if (($_SESSION['role'] ?? '') === 'admin') { ?>
            <a href="edit.php?id=<?php echo $recipe["id"]; ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1" title="Edit Recipe">
                <i class="bi bi-pencil"></i>
                <span>Edit</span>
            </a>
            <form method="POST" action="delete.php" class="d-inline m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this recipe for <?php echo htmlspecialchars(addslashes($recipe['menu_item_name'])); ?>? The dish will be marked as not available until it has a recipe again.');">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo $recipe["id"]; ?>">
                <button type="submit" class="btn btn-outline-danger btn-sm d-inline-flex align-items-center gap-1">
                    <i class="bi bi-trash"></i>
                    <span>Delete</span>
                </button>
            </form>
        <?php } ?>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 <?php echo $is_admin ? "col-lg-8" : ""; ?>">
        <div class="pos-card">
            <div class="pos-card-body p-0">
                <?php if (!$ingredient_list) { ?>
                    <p class="text-muted text-center py-5 mb-0">This recipe has no ingredients yet.</p>
                <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-3">Ingredient</th>
                                    <th class="text-end <?php echo $is_admin ? "" : "pe-3"; ?>">Quantity</th>
                                    <?php if ($is_admin) { ?>
                                        <th class="text-end">Rate</th>
                                        <th class="text-end pe-3">Cost</th>
                                    <?php } ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ingredient_list as $item) {
                                    $unit = htmlspecialchars($item["uom_symbol"] ?? $item["unit"], ENT_QUOTES, "UTF-8");
                                ?>
                                    <tr>
                                        <td class="ps-3 fw-semibold"><?php echo htmlspecialchars($item["material_name"], ENT_QUOTES, "UTF-8"); ?></td>
                                        <td class="text-end text-nowrap <?php echo $is_admin ? "" : "pe-3"; ?>"><?php echo htmlspecialchars(formatQuantityUom($item["quantity"], $item["allow_decimal"] ?? 1)) . " " . $unit; ?></td>
                                        <?php if ($is_admin) { ?>
                                            <td class="text-end text-nowrap text-muted"><?php echo $item["rate"] > 0 ? "Rs. " . number_format((float) $item["rate"], 2) . " / " . $unit : "No rate yet"; ?></td>
                                            <td class="text-end text-nowrap fw-semibold pe-3"><?php echo $item["rate"] > 0 ? "Rs. " . number_format($item["quantity"] * $item["rate"], 2) : "&mdash;"; ?></td>
                                        <?php } ?>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>

    <?php if ($is_admin) { ?>
        <div class="col-12 col-lg-4">
            <div class="pos-card">
                <div class="pos-card-body p-4">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Recipe cost</span>
                        <span class="fw-semibold"><?php echo $cost > 0 ? "Rs. " . number_format($cost, 2) : "&mdash;"; ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Menu price</span>
                        <span class="fw-semibold">Rs. <?php echo number_format($price, 2); ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline border-top pt-3 mt-3">
                        <span class="fw-semibold"><?php echo $profit < 0 ? "Loss" : "Profit"; ?></span>
                        <span class="text-end">
                            <?php if ($profit === null) { ?>
                                <span class="fs-4 fw-bold">&mdash;</span>
                            <?php } else { ?>
                                <span class="fs-4 fw-bold text-nowrap <?php echo $profit < 0 ? "text-danger" : "text-success"; ?>">Rs. <?php echo number_format(abs($profit), 2); ?></span>
                                <?php if ($price > 0) { ?><span class="text-muted small d-block"><?php echo number_format(abs($profit) / $price * 100, 1); ?>% of the price</span><?php } ?>
                            <?php } ?>
                        </span>
                    </div>
                    <?php if ($without_rate > 0) { ?>
                        <p class="text-danger small mt-2 mb-0">Ingredients without a rate: <?php echo $without_rate; ?>. The profit is shown once they have been purchased.</p>
                    <?php } ?>
                    <p class="text-muted small mt-3 mb-0">For 1 serving. Rates are the average price you paid for your stock.</p>
                </div>
            </div>
        </div>
    <?php } ?>
</div>

<?php

require_once "../includes/footer.php";

?>