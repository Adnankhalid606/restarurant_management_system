<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/order-service.php";

requireRole(["admin", "waiter"]);

$id = (int) ($_GET["id"] ?? 0);
$error = "";

/**
 * Load the order and its invoice, or explain why items cannot be added.
 */
function load_order_open_for_items(mysqli $conn, int $id, bool $lock = false): array
{
    $suffix = $lock ? " FOR UPDATE" : "";
    $stmt = mysqli_prepare($conn, "SELECT * FROM orders WHERE id = ?" . $suffix);
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$order) {
        throw new Exception("Record not found or invalid identifier.");
    }
    if ($_SESSION["role"] === "waiter" && (int) $order["waiter_id"] !== (int) $_SESSION["user_id"]) {
        throw new Exception("Access denied to requested order.");
    }
    if (!in_array($order["status"], ["pending", "preparing", "ready"], true)) {
        throw new Exception("Items can only be added while the order is open.");
    }

    $stmt = mysqli_prepare($conn, "SELECT id, payment_status, tax_type, tax_input FROM bills WHERE order_id = ?" . $suffix);
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $bill = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if ($bill && ($bill["payment_status"] === "paid" || get_bill_net_paid($conn, (int) $bill["id"]) > 0)) {
        throw new Exception("Payment has already been taken for this order. Please create a new order for the extra items.");
    }

    if ($bill && bill_amount_is_final($conn, (int) $bill["id"])) {
        throw new Exception("This invoice has a refund or write-off, so its amount is final. Please create a new order for the extra items.");
    }

    return [$order, $bill];
}

try {
    [$order] = load_order_open_for_items($conn, $id);
} catch (Exception $e) {
    $_SESSION["error"] = $e->getMessage();
    header("Location: index.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf_token()) {
        csrf_failure_response();
    }
    stop_duplicate_submit();

    $selected = [];
    foreach ((array) ($_POST["quantity"] ?? []) as $menu_item_id => $quantity) {
        if (is_scalar($quantity) && trim((string) $quantity) !== "" && (string) $quantity !== "0") {
            $selected[(int) $menu_item_id] = $quantity;
        }
    }

    begin_order_transaction($conn);
    try {
        if (empty($selected)) {
            throw new Exception("Please enter a quantity for at least one item.");
        }

        [$order, $bill] = load_order_open_for_items($conn, $id, true);

        $built = build_order_items($conn, array_keys($selected), array_values($selected));
        $new_total = round((float) $order["total_amount"] + $built["total"], 2);
        if ($new_total > 99999999.99) {
            throw new Exception("Order total exceeds the maximum permitted limit of 99,999,999.99.");
        }
        assert_stock_available($conn, $built["items"]);
        insert_order_items($conn, $id, $built["items"], true);

        // Food that was already ready goes back to the kitchen for the new items
        $new_status = $order["status"] === "ready" ? "preparing" : $order["status"];
        $stmt = mysqli_prepare($conn, "UPDATE orders SET total_amount = ?, status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "dsi", $new_total, $new_status, $id);
        mysqli_stmt_execute($stmt);

        // Keep the same invoice number and tax rate, and bring its amounts up to date
        if ($bill) {
            $tax = $bill["tax_type"] === "manual" ? (float) $bill["tax_input"] : percentage_of($new_total, (float) $bill["tax_input"]);
            $bill_total = round($new_total + $tax, 2);
            if ($bill_total > 99999999.99) {
                throw new Exception("Order total exceeds the maximum permitted limit of 99,999,999.99.");
            }
            $stmt = mysqli_prepare($conn, "UPDATE bills SET subtotal = ?, discount = 0, tax = ?, total_amount = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "dddi", $new_total, $tax, $bill_total, $bill["id"]);
            mysqli_stmt_execute($stmt);
        }

        log_activity($conn, "items added", "order", $id, "Rs. " . number_format($built["total"], 2) . ", new total Rs. " . number_format($new_total, 2));
        mysqli_commit($conn);

        $_SESSION["flash_success"] = "Items were added to Order #$id. New total: Rs. " . number_format($new_total, 2) . ".";
        finish_form("view.php?id=" . $id);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $error = $e instanceof mysqli_sql_exception ? "The items could not be saved. Please try again." : $e->getMessage();
        if ($e instanceof mysqli_sql_exception) {
            error_log("orders/add-items.php: " . $e->getMessage());
        }
    }
}

$menu_res = mysqli_query($conn, "SELECT id, name, category, price FROM menu_items WHERE is_available = 1 ORDER BY category ASC, name ASC");

$page_title = "Add Items";
$active_menu = "orders";

require_once "../includes/header.php";
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Add Items to Order #<?php echo $id; ?></h2>
        <p class="page-header-subtitle">
            Current total: Rs. <?php echo number_format($order["total_amount"], 2); ?>
        </p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="view.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Order</span>
        </a>
    </div>
</div>

<?php if ($error !== "") { ?>
    <div class="alert alert-danger d-flex align-items-center py-2 px-3 mb-3 border-danger-subtle" role="alert">
        <i class="bi bi-exclamation-triangle-fill text-danger me-2 fs-5"></i>
        <div class="small fw-medium"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    </div>
<?php } ?>

<?php if ($order["status"] === "ready") { ?>
    <div class="alert alert-warning py-2 px-3 mb-3 small">
        This order is ready. Adding items sends it back to the kitchen as "Preparing".
    </div>
<?php } ?>

<form method="POST" class="pos-card">
    <?php echo csrf_field(); ?>
    <div class="pos-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <label for="itemSearch" class="pos-card-title mb-0">Menu Items</label>
        <input type="search" id="itemSearch" class="form-control form-control-sm w-auto" placeholder="Search items" autocomplete="off">
    </div>
    <div class="pos-card-body p-0">
        <div class="table-responsive">
            <table class="table table-pos align-middle mb-0">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th>Category</th>
                        <th class="text-end">Price</th>
                        <th class="text-end" style="width: 130px;">Quantity</th>
                    </tr>
                </thead>
                <tbody id="itemRows">
                    <?php while ($m = mysqli_fetch_assoc($menu_res)) {
                        $posted_qty = $_POST["quantity"][$m["id"]] ?? "";
                    ?>
                        <tr>
                            <td class="fw-medium"><?php echo htmlspecialchars($m["name"], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-muted small"><?php echo htmlspecialchars($m["category"] ?? "", ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-end">Rs. <?php echo number_format($m["price"], 2); ?></td>
                            <td>
                                <input type="number" name="quantity[<?php echo (int) $m["id"]; ?>]" class="form-control form-control-sm text-end"
                                       min="0" max="<?php echo MAX_ITEM_QUANTITY; ?>" step="1" placeholder="0"
                                       aria-label="Quantity of <?php echo htmlspecialchars($m["name"], ENT_QUOTES, 'UTF-8'); ?>"
                                       value="<?php echo htmlspecialchars(is_scalar($posted_qty) ? (string) $posted_qty : "", ENT_QUOTES, 'UTF-8'); ?>">
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="p-3 border-top text-end">
        <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1">
            <i class="bi bi-plus-lg"></i>
            <span>Add to Order</span>
        </button>
    </div>
</form>

<script>
document.getElementById('itemSearch').addEventListener('input', function () {
    const query = this.value.trim().toLowerCase();
    document.querySelectorAll('#itemRows tr').forEach(function (row) {
        row.hidden = !row.textContent.toLowerCase().includes(query);
    });
});
// Enter in the search box filters only; it must not submit the order
document.getElementById('itemSearch').addEventListener('keydown', function (event) {
    if (event.key === 'Enter') event.preventDefault();
});
</script>

<?php

require_once "../includes/footer.php";

?>
