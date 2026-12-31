<?php
/**
 * Recipe form shared by create.php and edit.php. Expects $page_title, $recipe (null for a new one),
 * $ingredient_rows, $menu_item_id, $menu_items_list, $materials_list and $error_message.
 */
if (!isset($conn, $ingredient_rows)) {
    http_response_code(404);
    exit;
}
$active_menu = "recipes";
require_once "../includes/header.php";
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title"><?php echo htmlspecialchars($page_title, ENT_QUOTES, "UTF-8"); ?></h2>
        <p class="page-header-subtitle">Add what goes into 1 serving. The cost and profit are worked out for you.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="index.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Recipes</span>
        </a>
    </div>
</div>

<?php if (!empty($error_message)) { ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <div>
            <strong>The recipe was not saved:</strong> <?php echo htmlspecialchars($error_message); ?>
        </div>
    </div>
<?php } ?>

<form method="POST" id="recipeForm">
    <?php echo csrf_field(); ?>
    <div class="row g-4">
        <div class="col-12 col-lg-8">
            <div class="pos-card">
                <div class="pos-card-body p-4">
                    <?php if ($recipe) { ?>
                        <h3 class="fs-5 fw-semibold mb-4"><?php echo htmlspecialchars($recipe["menu_item_name"], ENT_QUOTES, "UTF-8"); ?></h3>
                    <?php } else { ?>
                        <label for="menuItemSelect" class="form-label pos-form-label">Dish <span class="text-danger">*</span></label>
                        <select name="menu_item_id" id="menuItemSelect" class="form-select pos-form-control" required>
                            <option value="">Select a dish without a recipe</option>
                            <?php foreach ($menu_items_list as $item) { ?>
                                <option value="<?php echo $item["id"]; ?>" data-price="<?php echo $item["price"]; ?>" <?php echo (int) $item["id"] === $menu_item_id ? "selected" : ""; ?>>
                                    <?php echo htmlspecialchars($item["name"], ENT_QUOTES, "UTF-8") . ($item["is_available"] ? "" : " (not available)"); ?>
                                </option>
                            <?php } ?>
                        </select>
                        <div class="mb-4"></div>
                    <?php } ?>

                    <div class="row gx-2 d-none d-md-flex text-muted small mb-2">
                        <div class="col-md-5">Ingredient</div>
                        <div class="col-md-3">Quantity</div>
                        <div class="col-md-3 text-end">Cost</div>
                    </div>
                    <div id="ingredients">
                        <?php foreach ($ingredient_rows as [$row_material_id, $row_quantity]) { ?>
                        <div class="ingredient-row row gx-2 align-items-center py-2 border-top">
                            <div class="col-12 col-md-5 mb-2 mb-md-0">
                                <select name="raw_material_id[]" class="form-select pos-form-control raw-material-select" aria-label="Ingredient" required>
                                    <option value="">Select ingredient</option>
                                    <?php foreach ($materials_list as $material) { ?>
                                        <option value="<?php echo $material["id"]; ?>" data-unit="<?php echo htmlspecialchars($material["unit"], ENT_QUOTES, "UTF-8"); ?>" data-rate="<?php echo $material["current_unit_cost"]; ?>" <?php echo (int) $material["id"] === $row_material_id ? "selected" : ""; ?>>
                                            <?php echo htmlspecialchars($material["name"], ENT_QUOTES, "UTF-8"); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="col-5 col-md-3">
                                <div class="input-group flex-nowrap">
                                    <input type="number" name="quantity[]" step="0.001" min="0.001" class="form-control pos-form-control text-end quantity-input" aria-label="Quantity for 1 serving" placeholder="0" value="<?php echo htmlspecialchars($row_quantity, ENT_QUOTES, "UTF-8"); ?>" required>
                                    <span class="input-group-text unit-label px-2"></span>
                                </div>
                            </div>
                            <div class="col-5 col-md-3 text-end">
                                <div class="row-cost fw-semibold text-nowrap">&mdash;</div>
                                <div class="row-rate text-muted small"></div>
                            </div>
                            <div class="col-2 col-md-1 text-end">
                                <button type="button" class="btn btn-outline-danger btn-sm" onclick="removeIngredient(this)" title="Remove ingredient" aria-label="Remove ingredient"><i class="bi bi-trash"></i></button>
                            </div>
                        </div>
                        <?php } ?>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm mt-3" onclick="addIngredient()"><i class="bi bi-plus-lg me-1"></i>Add Ingredient</button>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="pos-card">
                <div class="pos-card-body p-4">
                    <div aria-live="polite">
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Recipe cost</span>
                            <span id="totalCost" class="fw-semibold"></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">Menu price</span>
                            <span id="menuPrice" class="fw-semibold" data-price="<?php echo $recipe["price"] ?? ""; ?>"></span>
                        </div>
                        <div class="d-flex justify-content-between align-items-baseline border-top pt-3 mt-3">
                            <span id="profitLabel" class="fw-semibold">Profit</span>
                            <span class="text-end">
                                <span id="profit" class="fs-4 fw-bold text-nowrap"></span>
                                <span id="margin" class="text-muted small d-block"></span>
                            </span>
                        </div>
                        <p id="noRate" class="text-danger small mt-2 mb-0" hidden></p>
                    </div>
                    <p class="text-muted small mt-3 mb-4">For 1 serving. Rates are the average price you paid for your stock.</p>
                    <button type="submit" class="btn btn-primary w-100 mb-2"><?php echo $recipe ? "Save Changes" : "Create Recipe"; ?></button>
                    <a href="index.php" class="btn btn-outline-secondary w-100">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
const ingredients = document.getElementById("ingredients");
const menuItem = document.getElementById("menuItemSelect");

function rupees(amount) {
    return "Rs. " + Math.abs(amount).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function show(id, text) {
    document.getElementById(id).textContent = text;
}

function updateCost() {
    let total = 0, filled = 0, withoutRate = 0;
    ingredients.querySelectorAll(".ingredient-row").forEach(function (row) {
        const material = row.querySelector("select").selectedOptions[0];
        const quantity = Number(row.querySelector("input").value);
        const rate = Number(material.dataset.rate || 0);
        const unit = material.dataset.unit || "";
        const cost = quantity * rate;
        row.querySelector(".unit-label").textContent = unit || "unit";
        row.querySelector(".row-rate").textContent = !material.value ? "" : rate > 0 ? rupees(rate) + " / " + unit : "No rate yet";
        row.querySelector(".row-cost").textContent = material.value && rate > 0 && quantity > 0 ? rupees(cost) : "\u2014";
        if (material.value && quantity > 0) {
            filled++;
            withoutRate += rate > 0 ? 0 : 1;
            total += cost;
        }
    });

    const price = menuItem ? menuItem.selectedOptions[0].dataset.price : document.getElementById("menuPrice").dataset.price;
    const known = filled > 0 && withoutRate === 0 && price;
    const profit = Math.round((Number(price) - total) * 100) / 100;
    show("totalCost", filled > withoutRate ? rupees(total) : "\u2014");
    show("menuPrice", price ? rupees(Number(price)) : "\u2014");
    show("profitLabel", known && profit < 0 ? "Loss" : "Profit");
    show("profit", known ? rupees(profit) : "\u2014");
    show("margin", known && Number(price) > 0 ? (Math.abs(profit) / Number(price) * 100).toFixed(1) + "% of the price" : "");
    document.getElementById("profit").className = "fs-4 fw-bold text-nowrap" + (known ? (profit < 0 ? " text-danger" : " text-success") : "");
    const noRate = document.getElementById("noRate");
    noRate.hidden = withoutRate === 0;
    noRate.textContent = "Ingredients without a rate: " + withoutRate + ". The profit is shown once they have been purchased.";
}

function clearRow(row) {
    row.querySelector("select").value = "";
    row.querySelector("input").value = "";
}

function addIngredient() {
    const row = ingredients.querySelector(".ingredient-row").cloneNode(true);
    clearRow(row);
    ingredients.appendChild(row);
    updateCost();
    row.querySelector("select").focus();
}

function removeIngredient(button) {
    const row = button.closest(".ingredient-row");
    if (ingredients.children.length > 1) {
        row.remove();
    } else {
        clearRow(row);
    }
    updateCost();
}

document.getElementById("recipeForm").addEventListener("input", updateCost);
window.addEventListener("pageshow", updateCost);
updateCost();
</script>

<?php

require_once "../includes/footer.php";

?>