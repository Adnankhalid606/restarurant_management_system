<?php

require_once "../config/database.php";
require_once "../includes/role.php";

requireRole(["admin"]);

$error = "";
$tax_rate = (float) get_setting($conn, "tax_rate", "0");
$shown_rate = rtrim(rtrim(number_format($tax_rate, 2, ".", ""), "0"), ".");

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf_token()) {
        csrf_failure_response();
    }

    $shown_rate = is_string($_POST["tax_rate"] ?? null) ? trim($_POST["tax_rate"]) : "";
    if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $shown_rate) || (float) $shown_rate > 100) {
        $error = "Please enter a tax rate between 0 and 100 with at most 2 decimal places.";
    } else {
        $new_rate = number_format((float) $shown_rate, 2, ".", "");
        mysqli_begin_transaction($conn);
        $stmt = mysqli_prepare($conn, "INSERT INTO app_settings (name, value) VALUES ('tax_rate', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
        mysqli_stmt_bind_param($stmt, "s", $new_rate);
        mysqli_stmt_execute($stmt);
        if ((float) $new_rate !== $tax_rate) {
            log_activity($conn, "tax rate changed", "settings", null, number_format($tax_rate, 2) . "% to $new_rate%");
        }
        mysqli_commit($conn);
        $_SESSION["flash_success"] = "Tax rate saved. New invoices will use $new_rate%.";
        header("Location: index.php");
        exit;
    }
}

$page_title = "Tax Settings";
$active_menu = "settings";
require_once "../includes/header.php";
?>

<?php require "../includes/flash-messages.php"; ?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Tax Settings</h2>
        <p class="page-header-subtitle">The tax added to every new invoice</p>
    </div>
</div>

<?php if ($error !== "") { ?>
    <div class="alert alert-danger py-2 px-3 mb-3" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, "UTF-8"); ?></div>
<?php } ?>

<div class="row">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="pos-card">
            <div class="pos-card-header">
                <span class="pos-card-title"><i class="bi bi-percent text-primary me-2"></i>Sales Tax</span>
            </div>
            <div class="pos-card-body p-4">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <label for="taxRate" class="form-label pos-form-label">Tax rate <span class="text-danger">*</span></label>
                    <div class="input-group mb-2" style="max-width: 220px;">
                        <input type="number" id="taxRate" name="tax_rate" class="form-control pos-form-control" min="0" max="100" step="0.01" value="<?php echo htmlspecialchars($shown_rate, ENT_QUOTES, "UTF-8"); ?>" required>
                        <span class="input-group-text">%</span>
                    </div>
                    <p class="form-text text-muted mb-3">
                        Calculated on the subtotal before discount. Invoices that already exist keep their tax.
                        Waiters cannot change the tax; an admin can change it for one invoice when collecting the first payment.
                    </p>
                    <button type="submit" class="btn btn-primary">Save Tax Rate</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once "../includes/footer.php"; ?>
