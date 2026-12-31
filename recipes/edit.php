<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/recipe-service.php";

requireRole(["admin"]);

$id = (int) ($_GET["id"] ?? 0);
$stmt = mysqli_prepare($conn, "SELECT recipes.id, recipes.menu_item_id, menu_items.name AS menu_item_name, menu_items.price
    FROM recipes JOIN menu_items ON menu_items.id = recipes.menu_item_id WHERE recipes.id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$recipe = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$recipe) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$error_message = "";
$menu_item_id = (int) $recipe["menu_item_id"];
$menu_items_list = [];

$stmt = mysqli_prepare($conn, "SELECT raw_material_id, recipe_items.quantity, raw_materials.name, raw_materials.unit
    FROM recipe_items JOIN raw_materials ON raw_materials.id = raw_material_id WHERE recipe_id = ? ORDER BY recipe_items.id");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$ingredient_rows = [];
$before = [];
foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $item) {
    $ingredient_rows[] = [(int) $item["raw_material_id"], rtrim(rtrim($item["quantity"], "0"), ".")];
    $before[] = $item["name"] . " " . formatQuantityUom($item["quantity"]) . " " . $item["unit"];
}
$ingredient_rows = $ingredient_rows ?: [[0, ""]];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf_token()) {
        csrf_failure_response();
    }

    $ingredient_rows = posted_recipe_rows($_POST["raw_material_id"] ?? [], $_POST["quantity"] ?? []) ?: $ingredient_rows;

    mysqli_begin_transaction($conn);
    try {
        $summary = save_recipe_items($conn, $id, $_POST["raw_material_id"] ?? [], $_POST["quantity"] ?? []);
        log_activity($conn, "edited", "recipe", $id, $recipe["menu_item_name"] . ". Before: " . implode(", ", $before) . ". After: $summary");
        mysqli_commit($conn);

        $_SESSION["flash_success"] = "Recipe for " . $recipe["menu_item_name"] . " was updated.";
        header("Location: view.php?id=" . $id);
        exit;
    } catch (RuntimeException $e) {
        mysqli_rollback($conn);
        if ($e instanceof mysqli_sql_exception) {
            throw $e;
        }
        $error_message = $e->getMessage();
    }
}

$materials_list = mysqli_fetch_all(mysqli_query($conn, "SELECT id, name, unit, current_unit_cost FROM raw_materials ORDER BY name ASC"), MYSQLI_ASSOC);

$page_title = "Edit Recipe";
require "form.php";
