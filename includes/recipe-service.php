<?php
/**
 * Check the submitted ingredients and save them as the recipe's ingredients.
 * Call inside an open transaction; throws when something is wrong.
 *
 * @return string Short list of the ingredients for the activity log
 */
function save_recipe_items(mysqli $conn, int $recipe_id, $material_ids, $quantities): string
{
    $items = [];
    foreach (posted_recipe_rows($material_ids, $quantities) as $i => [$material_id, $quantity]) {
        if ($material_id <= 0) {
            continue;
        }
        $check = validateMaterialQuantity($conn, $material_id, $quantity, "Ingredient #" . ($i + 1) . " quantity");
        if (!$check["valid"]) {
            throw new RuntimeException($check["error"]);
        }
        if (isset($items[$material_id])) {
            throw new RuntimeException($check["material"]["name"] . " is in the list twice. Please enter it once with the full quantity.");
        }
        $items[$material_id] = $check;
    }
    if (!$items) {
        throw new RuntimeException("Please add at least one ingredient. Without ingredients no stock would be deducted for this dish.");
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM recipe_items WHERE recipe_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $recipe_id);
    mysqli_stmt_execute($stmt);

    $stmt = mysqli_prepare($conn, "INSERT INTO recipe_items (recipe_id, raw_material_id, quantity) VALUES (?, ?, ?)");
    $summary = [];
    foreach ($items as $material_id => $item) {
        mysqli_stmt_bind_param($stmt, "iid", $recipe_id, $material_id, $item["quantity"]);
        mysqli_stmt_execute($stmt);
        $summary[] = $item["material"]["name"] . " " . formatQuantityUom($item["quantity"]) . " " . $item["material"]["uom_symbol"];
    }
    return implode(", ", $summary);
}

/** @return array<int, array{int, string}> Material and quantity of each submitted row */
function posted_recipe_rows($material_ids, $quantities): array
{
    if (!is_array($material_ids) || !is_array($quantities)) {
        return [];
    }
    $rows = [];
    foreach (array_values($material_ids) as $i => $material_id) {
        $quantity = array_values($quantities)[$i] ?? "";
        $rows[] = [is_scalar($material_id) ? (int) $material_id : 0, is_scalar($quantity) ? trim((string) $quantity) : ""];
    }
    return $rows;
}
