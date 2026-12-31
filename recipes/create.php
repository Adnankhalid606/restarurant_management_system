<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/recipe-service.php";

requireRole(["admin"]);

$error_message = "";
$recipe = null;
$menu_item_id = (int) ($_GET["menu_item_id"] ?? 0);
$ingredient_rows = [[0, ""]];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf_token()) {
        csrf_failure_response();
    }
    stop_duplicate_submit();

    $menu_item_id = (int) ($_POST["menu_item_id"] ?? 0);
    $ingredient_rows = posted_recipe_rows($_POST["raw_material_id"] ?? [], $_POST["quantity"] ?? []) ?: $ingredient_rows;

    mysqli_begin_transaction($conn);
    try {
        // Lock the dish, so two people cannot create its recipe at the same time
        $stmt = mysqli_prepare($conn, "SELECT name, is_available, EXISTS (SELECT 1 FROM recipes WHERE menu_item_id = menu_items.id) AS has_recipe
            FROM menu_items WHERE id = ? FOR UPDATE");
        mysqli_stmt_bind_param($stmt, "i", $menu_item_id);
        mysqli_stmt_execute($stmt);
        $dish = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$dish) {
            throw new RuntimeException("Please select a valid menu item.");
        }
        if ($dish["has_recipe"]) {
            throw new RuntimeException("This dish already has a recipe. Please edit that one instead.");
        }

        $stmt = mysqli_prepare($conn, "INSERT INTO recipes (menu_item_id) VALUES (?)");
        mysqli_stmt_bind_param($stmt, "i", $menu_item_id);
        mysqli_stmt_execute($stmt);
        $recipe_id = (int) mysqli_insert_id($conn);

        $summary = save_recipe_items($conn, $recipe_id, $_POST["raw_material_id"] ?? [], $_POST["quantity"] ?? []);
        log_activity($conn, "created", "recipe", $recipe_id, $dish["name"] . ": $summary");
        mysqli_commit($conn);

        $_SESSION["flash_success"] = "Recipe for " . $dish["name"] . " was created."
            . ($dish["is_available"] ? "" : " The dish is still marked as not available; you can change that in Menu Items.");
        finish_form("view.php?id=" . $recipe_id);
    } catch (RuntimeException $e) {
        mysqli_rollback($conn);
        if ($e instanceof mysqli_sql_exception) {
            throw $e;
        }
        $error_message = $e->getMessage();
    }
}

$menu_items_list = mysqli_fetch_all(mysqli_query($conn, "SELECT id, name, price, is_available FROM menu_items
    WHERE NOT EXISTS (SELECT 1 FROM recipes WHERE menu_item_id = menu_items.id) ORDER BY name ASC"), MYSQLI_ASSOC);
$materials_list = mysqli_fetch_all(mysqli_query($conn, "SELECT id, name, unit, current_unit_cost FROM raw_materials ORDER BY name ASC"), MYSQLI_ASSOC);

$page_title = "Create Recipe";
require "form.php";
