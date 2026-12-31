<?php

require_once "../config/database.php";
require_once "../includes/role.php";
require_once "../includes/pagination.php";

requireRole(["admin"]);

$q = trim($_GET["q"] ?? "");
$entity = trim($_GET["entity"] ?? "");

$where = "WHERE (? = '' OR entity = ?) AND (? = '' OR CONCAT_WS(' ', user_name, action, entity, entity_id, details) LIKE ?)";
$like = "%" . addcslashes($q, "%_\\") . "%";
$filter = [$entity, $entity, $q, $like];

$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM audit_log $where");
mysqli_stmt_bind_param($stmt, "ssss", ...$filter);
mysqli_stmt_execute($stmt);
$total = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["total"];

$pg = get_pagination_params();
$pagination = finalize_pagination($total, $pg["page"], $pg["per_page"]);

$stmt = mysqli_prepare($conn, "SELECT * FROM audit_log $where ORDER BY id DESC LIMIT ? OFFSET ?");
mysqli_stmt_bind_param($stmt, "ssssii", ...array_merge($filter, [$pagination["per_page"], $pagination["offset"]]));
mysqli_stmt_execute($stmt);
$entries = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

$entities = array_column(mysqli_fetch_all(mysqli_query($conn, "SELECT DISTINCT entity FROM audit_log ORDER BY entity"), MYSQLI_ASSOC), "entity");

$page_title = "Activity Log";
$active_menu = "activity";
require_once "../includes/header.php";
?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Activity Log</h2>
        <p class="page-header-subtitle">Who cancelled, deleted, discounted, refunded or changed something, when and why</p>
    </div>
</div>

<div class="pos-card">
    <div class="pos-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="pos-card-title"><i class="bi bi-clock-history text-primary me-2"></i>Activity</span>
        <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
            <label for="activitySearch" class="visually-hidden">Search activity</label>
            <input type="search" class="form-control form-control-sm" style="width: 200px;" id="activitySearch" name="q" value="<?php echo htmlspecialchars($q, ENT_QUOTES, "UTF-8"); ?>" placeholder="Name, reason, number...">
            <label for="activityEntity" class="visually-hidden">Type</label>
            <select class="form-select form-select-sm" style="width: auto;" id="activityEntity" name="entity" onchange="this.form.submit()">
                <option value="">All types</option>
                <?php foreach ($entities as $option) { ?>
                    <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, "UTF-8"); ?>" <?php echo $option === $entity ? "selected" : ""; ?>><?php echo htmlspecialchars(ucfirst($option), ENT_QUOTES, "UTF-8"); ?></option>
                <?php } ?>
            </select>
            <button type="submit" class="btn btn-outline-primary btn-sm">Search</button>
            <?php if ($q !== "" || $entity !== "") { ?>
                <a href="index.php" class="btn btn-outline-secondary btn-sm">Clear</a>
            <?php } ?>
        </form>
    </div>
    <div class="pos-card-body p-0">
        <?php if (!$entries) { ?>
            <div class="text-center py-5">
                <h5 class="fw-semibold text-dark">No activity found</h5>
                <p class="text-muted small mb-0"><?php echo $q !== "" || $entity !== "" ? "Try another search or type." : "Cancellations, deletions, discounts and other changes will be listed here from now on."; ?></p>
            </div>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-3">When</th>
                            <th>Who</th>
                            <th>What</th>
                            <th class="pe-3" style="min-width: 260px;">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($entries as $entry) { ?>
                            <tr>
                                <td class="ps-3 small text-nowrap"><?php echo formatDateTime($entry["created_at"]); ?></td>
                                <td class="small"><?php echo htmlspecialchars($entry["user_name"], ENT_QUOTES, "UTF-8"); ?></td>
                                <td class="small fw-semibold"><?php echo htmlspecialchars(ucfirst($entry["entity"]) . ($entry["entity_id"] !== null ? " #" . $entry["entity_id"] : "") . ": " . $entry["action"], ENT_QUOTES, "UTF-8"); ?></td>
                                <td class="pe-3 small text-break"><?php echo htmlspecialchars($entry["details"], ENT_QUOTES, "UTF-8"); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php render_pagination_bar($pagination); ?>
        <?php } ?>
    </div>
</div>

<?php require_once "../includes/footer.php"; ?>
