<?php

require_once "../config/database.php";
require_once "../includes/role.php";

requireRole(["admin"]);

$materials = mysqli_query(
    $conn,
    "SELECT id, name, unit, current_stock
     FROM raw_materials
     ORDER BY name ASC"
);

$error = "";
$all_reasons = get_inventory_adjustment_reasons();

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf_token()) {
        csrf_failure_response();
    }
    stop_duplicate_submit();

    $raw_material_id = isset($_POST["raw_material_id"]) ? (int) $_POST["raw_material_id"] : 0;
    $type = trim($_POST["type"] ?? "");
    $adjustment_reason = trim($_POST["adjustment_reason"] ?? "");
    $quantity_raw = trim($_POST["quantity"] ?? "");
    $notes = trim($_POST["notes"] ?? "");
    $acting_user_id = (int) ($_SESSION["user_id"] ?? 0);

    $posted_material_id = $raw_material_id;
    $posted_type = $type;
    $posted_reason = $adjustment_reason;
    $posted_qty = $quantity_raw;
    $posted_notes = $notes;

    $res = record_inventory_adjustment(
        $conn,
        $raw_material_id,
        $type,
        $adjustment_reason,
        $quantity_raw,
        $notes,
        $acting_user_id
    );

    if ($res["success"]) {
        finish_form("materials.php");
    } else {
        $error = $res["error"];
    }
}

$posted_notes = $posted_notes ?? "";

$page_title = "Record Stock Adjustment";
$active_menu = "inventory";

require_once "../includes/header.php";

$posted_mat = $_POST["raw_material_id"] ?? "";
$posted_type = $_POST["type"] ?? "adjustment_out";
$posted_reason = $_POST["adjustment_reason"] ?? "";
$posted_qty = $_POST["quantity"] ?? "";
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Record Stock Transaction</h2>
        <p class="page-header-subtitle">Post a physical inventory movement, supplier intake, or manual adjustment</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="materials.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left"></i>
            <span>Back to Materials</span>
        </a>
        <a href="transactions.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
            <i class="bi bi-clock-history"></i>
            <span>Audit Log</span>
        </a>
    </div>
</div>

<div class="row justify-content-center">
    <div class="col-12 col-md-8 col-lg-6">
        <?php if ($error !== "") { ?>
            <div class="alert alert-danger d-flex align-items-center mb-4 shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill fs-5 me-2 flex-shrink-0"></i>
                <div>
                    <strong>Inventory Error:</strong> <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            </div>
        <?php } ?>

        <div class="pos-card shadow-sm">
            <div class="pos-card-header rb-surface-subtle">
                <span class="pos-card-title">
                    <i class="bi bi-arrow-left-right text-primary me-2"></i>Stock Movement Record
                </span>
                <span class="rb-pill">Inventory Mutation</span>
            </div>
            <div class="pos-card-body p-4">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <!-- Raw Material Selection -->
                    <div class="mb-3">
                        <label for="materialSelect" class="form-label pos-form-label">
                            Target Raw Material <span class="text-danger">*</span>
                        </label>
                        <select name="raw_material_id" id="materialSelect" class="form-select pos-form-control py-2 fs-6 searchable-select-enabled" data-searchable-portal="true" data-placeholder="Search raw material..." required>
                            <option value="">-- Choose Raw Material --</option>
                            <?php 
                            mysqli_data_seek($materials, 0);
                            while ($material = mysqli_fetch_assoc($materials)) { 
                                $selected = ($material["id"] == $posted_mat) ? "selected" : "";
                            ?>
                                <option value="<?php echo $material["id"]; ?>" 
                                        data-unit="<?php echo htmlspecialchars($material["unit"], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-stock="<?php echo $material["current_stock"]; ?>"
                                        <?php echo $selected; ?>>
                                    <?php echo htmlspecialchars($material["name"], ENT_QUOTES, 'UTF-8'); ?> &bull; Current: <?php echo $material["current_stock"]; ?> <?php echo htmlspecialchars($material["unit"], ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php } ?>
                        </select>
                        <div class="form-text text-muted small">Select the storeroom item being adjusted.</div>
                    </div>

                    <!-- Transaction Type -->
                    <div class="mb-3">
                        <label for="transactionType" class="form-label pos-form-label">
                            Adjustment Direction <span class="text-danger">*</span>
                        </label>
                        <select name="type" id="transactionType" class="form-select pos-form-control py-2" required>
                            <option value="adjustment_in" <?php if ($posted_type === "adjustment_in") echo "selected"; ?>>
                                Adjustment In (+ Stock Increase)
                            </option>
                            <option value="adjustment_out" <?php if ($posted_type === "adjustment_out") echo "selected"; ?>>
                                Adjustment Out (&minus; Stock Decrease)
                            </option>
                        </select>
                        <div class="form-text text-muted small">
                            Supplier purchases must be recorded in <a href="../purchases/create.php">Purchases</a>.
                        </div>
                    </div>

                    <!-- Adjustment Reason / Category -->
                    <div class="mb-3">
                        <label for="adjustmentReason" class="form-label pos-form-label">
                            Adjustment Reason / Category <span class="text-danger">*</span>
                        </label>
                        <select name="adjustment_reason" id="adjustmentReason" class="form-select pos-form-control py-2" required>
                            <option value="">-- Select Reason --</option>
                        </select>
                        <div class="form-text text-muted small">Only wastage, damage, and theft/loss are classified as wastage expense in P&amp;L.</div>
                    </div>

                    <!-- Quantity Input -->
                    <div class="mb-4">
                        <label for="quantityInput" class="form-label pos-form-label">
                            Transaction Quantity <span class="text-danger">*</span>
                        </label>
                        <div class="input-group">
                            <input
                                type="number"
                                class="form-control pos-form-control py-2 fw-semibold fs-6"
                                id="quantityInput"
                                name="quantity"
                                step="0.001"
                                min="0.001"
                                placeholder="0.000"
                                value="<?php echo htmlspecialchars($posted_qty, ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                            <span class="input-group-text bg-light text-muted" id="unitLabel">Units</span>
                        </div>
                        <div class="form-text text-muted small">Amount to add or subtract based on chosen transaction type.</div>
                    </div>

                    <!-- Notes / Reason -->
                    <div class="mb-4">
                        <label for="notesInput" class="form-label pos-form-label">
                            Audit Reason / Notes
                        </label>
                        <input
                            type="text"
                            class="form-control pos-form-control py-2"
                            id="notesInput"
                            name="notes"
                            maxlength="255"
                            placeholder="e.g. Spoilage write-off, physical count reconciliation"
                            value="<?php echo htmlspecialchars($posted_notes, ENT_QUOTES, 'UTF-8'); ?>"
                        >
                        <div class="form-text text-muted small">Provide context for financial audit and inventory reconciliation.</div>
                    </div>

                    <!-- Live Effect Explanatory Notice -->
                    <div class="alert alert-light border py-2 px-3 small text-muted mb-4 d-flex align-items-center gap-2" id="impactNotice">
                        <i class="bi bi-info-circle text-primary fs-5 flex-shrink-0"></i>
                        <span id="noticeText">
                            This transaction will immediately mutate on-hand inventory levels and create a permanent audit log entry.
                        </span>
                    </div>

                    <!-- Actions -->
                    <div class="d-flex align-items-center justify-content-end gap-2 pt-3 border-top">
                        <a href="materials.php" class="btn btn-outline-secondary px-3">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-primary px-4 d-inline-flex align-items-center gap-1 shadow-sm">
                            <i class="bi bi-check-lg"></i>
                            <span>Add Transaction</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="../assets/js/searchable-select.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const matSelect = document.getElementById('materialSelect');
    const typeSelect = document.getElementById('transactionType');
    const reasonSelect = document.getElementById('adjustmentReason');
    const unitLabel = document.getElementById('unitLabel');
    const noticeText = document.getElementById('noticeText');

    const reasonMap = <?php echo json_encode($all_reasons, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const initialReason = <?php echo json_encode($posted_reason, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

    function populateReasons() {
        const type = typeSelect.value;
        const options = reasonMap[type] || {};
        const prev = reasonSelect.value || initialReason;
        reasonSelect.innerHTML = '<option value="">-- Select Reason --</option>';
        Object.keys(options).forEach(function(key) {
            const opt = document.createElement('option');
            opt.value = key;
            opt.textContent = options[key];
            if (key === prev) {
                opt.selected = true;
            }
            reasonSelect.appendChild(opt);
        });
    }

    function updateDetails() {
        const opt = matSelect.options[matSelect.selectedIndex];
        const unit = opt ? opt.getAttribute('data-unit') : '';
        if (unit) {
            unitLabel.textContent = unit;
        } else {
            unitLabel.textContent = 'Units';
        }

        const type = typeSelect.value;
        if (type === 'adjustment_in') {
            noticeText.innerHTML = '<strong>Stock Inflow:</strong> Entered quantity will be <strong>added (+)</strong> to current stock.';
        } else {
            noticeText.innerHTML = '<strong>Stock Outflow:</strong> Entered quantity will be <strong>subtracted (&minus;)</strong> from current stock.';
        }
    }

    matSelect.addEventListener('change', updateDetails);
    typeSelect.addEventListener('change', function() {
        populateReasons();
        updateDetails();
    });
    populateReasons();
    updateDetails();
});
</script>

<?php

require_once "../includes/footer.php";

?>