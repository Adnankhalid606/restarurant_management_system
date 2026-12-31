<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/purchase-service.php";

requireRole(["admin"]);

$id = (int) ($_GET["id"] ?? 0);
$stmt = mysqli_prepare($conn, "SELECT purchases.*, suppliers.name AS supplier_name
    FROM purchases LEFT JOIN suppliers ON suppliers.id = purchases.supplier_id
    WHERE purchases.id = ?");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$purchase = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$purchase) {
    $_SESSION["error"] = "Record not found or invalid identifier.";
    header("Location: index.php");
    exit;
}

$po_number = "#PO-" . str_pad((string) $id, 3, "0", STR_PAD_LEFT);
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!verify_csrf_token()) {
        csrf_failure_response();
    }
    stop_duplicate_submit();

    $reason = posted_reason();
    $quantities = is_array($_POST["quantity"] ?? null) ? $_POST["quantity"] : [];

    mysqli_begin_transaction($conn);
    try {
        if ($reason === "") {
            throw new RuntimeException("Please enter a reason for the return.");
        }
        $returned = return_purchase_items($conn, $id, $quantities, $reason);
        mysqli_commit($conn);
        $_SESSION["flash_success"] = "Goods worth Rs. " . number_format($returned, 2) . " were returned. Stock and the supplier balance are updated.";
        finish_form("view.php?id=" . $id);
    } catch (mysqli_sql_exception $e) {
        mysqli_rollback($conn);
        throw $e;
    } catch (RuntimeException $e) {
        mysqli_rollback($conn);
        $error = $e->getMessage();
    }
}

$items = get_purchase_items_with_returns($conn, $id);

$page_title = "Return Goods from " . $po_number;
$active_menu = "purchases";
require_once "../includes/header.php";
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title"><?php echo htmlspecialchars($page_title, ENT_QUOTES, "UTF-8"); ?></h2>
        <p class="page-header-subtitle"><?php echo htmlspecialchars($purchase["supplier_name"] ?? "Supplier", ENT_QUOTES, "UTF-8"); ?> &bull; <?php echo formatDate($purchase["purchase_date"]); ?></p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="view.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Purchase</span>
        </a>
    </div>
</div>

<?php if ($error !== "") { ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <div><?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?></div>
    </div>
<?php } ?>

<form method="POST">
    <?php echo csrf_field(); ?>
    <div class="pos-card">
        <div class="pos-card-header">
            <span class="pos-card-title"><i class="bi bi-arrow-return-left text-primary me-2"></i>What are you sending back?</span>
        </div>
        <div class="pos-card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">Raw Material</th>
                            <th style="min-width: 120px;">Return quantity</th>
                            <th class="text-end">Purchased</th>
                            <th class="text-end">Already returned</th>
                            <th class="text-end">In stock now</th>
                            <th class="text-end pe-3">Unit price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item) {
                            $decimals = $item["allow_decimal"] ?? 1;
                            $max = max(0, min(round((float) $item["quantity"] - (float) $item["returned_quantity"], 3), (float) $item["current_stock"]));
                            $unit = htmlspecialchars($item["unit_label"] ?? "", ENT_QUOTES, "UTF-8");
                            $posted = $_POST["quantity"][$item["id"]] ?? "";
                        ?>
                            <tr>
                                <td class="ps-3 fw-semibold"><?php echo htmlspecialchars($item["material_name"], ENT_QUOTES, "UTF-8"); ?></td>
                                <td>
                                    <input type="number" class="form-control form-control-sm font-monospace" name="quantity[<?php echo $item["id"]; ?>]"
                                           aria-label="Return quantity for <?php echo htmlspecialchars($item["material_name"], ENT_QUOTES, "UTF-8"); ?>"
                                           min="0" max="<?php echo $max; ?>" step="<?php echo (int) $decimals === 0 ? "1" : "0.001"; ?>" placeholder="0"
                                           value="<?php echo htmlspecialchars(is_string($posted) ? $posted : "", ENT_QUOTES, "UTF-8"); ?>" <?php echo $max <= 0 ? "disabled" : ""; ?>>
                                </td>
                                <td class="text-end font-monospace"><?php echo formatQuantityUom($item["quantity"], $decimals) . " " . $unit; ?></td>
                                <td class="text-end font-monospace"><?php echo formatQuantityUom($item["returned_quantity"], $decimals) . " " . $unit; ?></td>
                                <td class="text-end font-monospace"><?php echo formatQuantityUom($item["current_stock"], $decimals) . " " . $unit; ?></td>
                                <td class="text-end pe-3 font-monospace">Rs. <?php echo number_format((float) $item["unit_price"], 2); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">
                <label for="returnReason" class="form-label pos-form-label">Reason <span class="text-danger">*</span></label>
                <input type="text" class="form-control pos-form-control" id="returnReason" name="reason" minlength="3" maxlength="255" required
                       value="<?php echo htmlspecialchars(is_string($_POST["reason"] ?? "") ? ($_POST["reason"] ?? "") : "", ENT_QUOTES, "UTF-8"); ?>" placeholder="e.g. damaged on delivery, wrong item">
                <div class="form-text text-muted small">The returned value is taken off this purchase. If you already paid for it, you can record the supplier's refund afterwards.</div>
            </div>
        </div>
        <div class="pos-card-footer bg-light p-3 border-top d-flex justify-content-end gap-2">
            <a href="view.php?id=<?php echo $id; ?>" class="btn btn-outline-secondary px-3">Cancel</a>
            <button type="submit" class="btn btn-primary px-4 d-inline-flex align-items-center gap-1">
                <i class="bi bi-arrow-return-left"></i>
                <span>Save Return</span>
            </button>
        </div>
    </div>
</form>

<?php require_once "../includes/footer.php"; ?>
