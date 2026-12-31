<?php

require_once "./includes/auth.php";
require_once "./config/database.php";

$role = $_SESSION["role"] ?? "";
$user_id = (int) ($_SESSION["user_id"] ?? 0);
$user_name = $_SESSION["user_name"] ?? "Staff";
$user_email = $_SESSION["user_email"] ?? "";

$page_title = "Restaurant Dashboard";
$page_subtitle = "Live Operational Command Center";
$active_menu = "dashboard";

// Live role-tailored operational KPIs (read-only)
$kpi_today_sales = 0.0;
$kpi_open_orders = 0;
$kpi_tables_occupied = 0;
$kpi_tables_total = 0;
$kpi_tables_available = 0;
$kpi_unpaid_invoices = 0;
$kpi_low_stock = 0;
$kpi_kds_pending = 0;
$kpi_kds_preparing = 0;
$kpi_kds_ready = 0;

if ($role === "admin") {
    if ($r = mysqli_query($conn, "SELECT COALESCE(SUM(COALESCE(bills.subtotal - bills.discount, orders.total_amount)), 0) AS s
        FROM orders LEFT JOIN bills ON bills.order_id = orders.id
        WHERE orders.status = 'completed' AND orders.completed_at >= CURDATE()")) {
        $kpi_today_sales = (float) (mysqli_fetch_assoc($r)['s'] ?? 0);
    }
    if ($r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM orders WHERE status IN ('pending', 'preparing', 'ready')")) {
        $kpi_open_orders = (int) (mysqli_fetch_assoc($r)['c'] ?? 0);
    }
    if ($r = mysqli_query($conn, "SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) AS occ FROM restaurant_tables")) {
        $row = mysqli_fetch_assoc($r);
        $kpi_tables_total = (int) ($row['total'] ?? 0);
        $kpi_tables_occupied = (int) ($row['occ'] ?? 0);
    }
    if ($r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM bills WHERE payment_status IN ('unpaid', 'partial')")) {
        $kpi_unpaid_invoices = (int) (mysqli_fetch_assoc($r)['c'] ?? 0);
    }
    if ($r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM raw_materials WHERE current_stock <= minimum_stock")) {
        $kpi_low_stock = (int) (mysqli_fetch_assoc($r)['c'] ?? 0);
    }
} elseif ($role === "waiter") {
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM orders WHERE waiter_id = ? AND status IN ('pending', 'preparing', 'ready')");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $kpi_open_orders = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'] ?? 0);
        mysqli_stmt_close($stmt);
    }
    if ($r = mysqli_query($conn, "SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS avail FROM restaurant_tables")) {
        $row = mysqli_fetch_assoc($r);
        $kpi_tables_total = (int) ($row['total'] ?? 0);
        $kpi_tables_available = (int) ($row['avail'] ?? 0);
    }
    if ($r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM bills JOIN orders ON orders.id = bills.order_id WHERE bills.payment_status = 'unpaid' AND orders.waiter_id = " . $user_id)) {
        $kpi_unpaid_invoices = (int) (mysqli_fetch_assoc($r)['c'] ?? 0);
    }
} elseif ($role === "kitchen") {
    if ($r = mysqli_query($conn, "SELECT SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS p, SUM(CASE WHEN status='preparing' THEN 1 ELSE 0 END) AS pr, SUM(CASE WHEN status='ready' THEN 1 ELSE 0 END) AS rd FROM orders WHERE status IN ('pending','preparing','ready')")) {
        $row = mysqli_fetch_assoc($r);
        $kpi_kds_pending = (int) ($row['p'] ?? 0);
        $kpi_kds_preparing = (int) ($row['pr'] ?? 0);
        $kpi_kds_ready = (int) ($row['rd'] ?? 0);
    }
    if ($r = mysqli_query($conn, "SELECT COUNT(*) AS c FROM raw_materials WHERE current_stock <= minimum_stock")) {
        $kpi_low_stock = (int) (mysqli_fetch_assoc($r)['c'] ?? 0);
    }
}

require_once "./includes/header.php";

?>

<!-- Page Header Bar -->
<div class="page-header-bar">
    <div>
        <h2 class="page-header-title">Welcome back, <?php echo htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="page-header-subtitle">
            Role: <span class="badge bg-primary-subtle text-primary border border-primary-subtle text-capitalize fw-semibold"><?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?></span>
            &bull; RestoBar POS System
        </p>
    </div>
    <div class="d-flex align-items-center gap-2 rb-text-muted small">
        <i class="bi bi-calendar3"></i>
        <span><?php echo formatDate('now'); ?></span>
    </div>
</div>

<!-- Live Role-Based KPI Strip -->
<div class="row g-3 mb-4 rb-tabular">
    <?php if ($role === "admin") { ?>
        <div class="col-6 col-xl-3">
            <a href="./reports/sales.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">Today's Net Sales</span>
                        <span class="fs-5 fw-bold rb-text-primary">Rs. <?php echo number_format($kpi_today_sales, 2); ?></span>
                    </div>
                    <div class="badge-subtle badge-status-completed p-2 rounded">
                        <i class="bi bi-cash-stack fs-4"></i>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a href="./orders/index.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">Active Orders</span>
                        <span class="fs-4 fw-bold rb-text-primary"><?php echo $kpi_open_orders; ?></span>
                    </div>
                    <div class="badge-subtle badge-status-pending p-2 rounded">
                        <i class="bi bi-receipt fs-4"></i>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a href="./table/index.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">Tables Occupied</span>
                        <span class="fs-4 fw-bold rb-text-primary"><?php echo $kpi_tables_occupied; ?> <span class="fs-6 fw-normal rb-text-muted">/ <?php echo $kpi_tables_total; ?></span></span>
                    </div>
                    <div class="badge-subtle badge-status-ready p-2 rounded">
                        <i class="bi bi-grid-3x3-gap fs-4"></i>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a href="<?php echo $kpi_low_stock > 0 ? './inventory/materials.php' : './invoices/index.php'; ?>" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block"><?php echo $kpi_low_stock > 0 ? 'Low Stock Alerts' : 'Pending Invoices'; ?></span>
                        <span class="fs-4 fw-bold <?php echo $kpi_low_stock > 0 ? 'text-danger' : 'rb-text-primary'; ?>">
                            <?php echo $kpi_low_stock > 0 ? $kpi_low_stock : $kpi_unpaid_invoices; ?>
                        </span>
                    </div>
                    <div class="badge-subtle <?php echo $kpi_low_stock > 0 ? 'badge-status-cancelled' : 'badge-status-partial'; ?> p-2 rounded">
                        <i class="bi <?php echo $kpi_low_stock > 0 ? 'bi-exclamation-triangle-fill' : 'bi-receipt-cutoff'; ?> fs-4"></i>
                    </div>
                </div>
            </a>
        </div>
    <?php } elseif ($role === "waiter") { ?>
        <div class="col-12 col-sm-4">
            <a href="./orders/index.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">My Active Orders</span>
                        <span class="fs-4 fw-bold rb-text-primary"><?php echo $kpi_open_orders; ?></span>
                    </div>
                    <div class="badge-subtle badge-status-pending p-2 rounded"><i class="bi bi-receipt fs-4"></i></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-sm-4">
            <a href="./table/index.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">Available Tables</span>
                        <span class="fs-4 fw-bold text-success"><?php echo $kpi_tables_available; ?> <span class="fs-6 fw-normal rb-text-muted">/ <?php echo $kpi_tables_total; ?></span></span>
                    </div>
                    <div class="badge-subtle badge-status-available p-2 rounded"><i class="bi bi-grid-3x3-gap fs-4"></i></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-sm-4">
            <a href="./invoices/index.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">Unpaid Invoices</span>
                        <span class="fs-4 fw-bold rb-text-primary"><?php echo $kpi_unpaid_invoices; ?></span>
                    </div>
                    <div class="badge-subtle badge-status-partial p-2 rounded"><i class="bi bi-receipt-cutoff fs-4"></i></div>
                </div>
            </a>
        </div>
    <?php } elseif ($role === "kitchen") { ?>
        <div class="col-6 col-xl-3">
            <a href="./kitchen/index.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">New Tickets</span>
                        <span class="fs-4 fw-bold text-warning"><?php echo $kpi_kds_pending; ?></span>
                    </div>
                    <div class="badge-subtle badge-status-pending p-2 rounded"><i class="bi bi-clock fs-4"></i></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a href="./kitchen/index.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">Preparing</span>
                        <span class="fs-4 fw-bold rb-text-primary"><?php echo $kpi_kds_preparing; ?></span>
                    </div>
                    <div class="badge-subtle badge-status-ready p-2 rounded"><i class="bi bi-fire fs-4"></i></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a href="./kitchen/index.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">Ready to Serve</span>
                        <span class="fs-4 fw-bold text-success"><?php echo $kpi_kds_ready; ?></span>
                    </div>
                    <div class="badge-subtle badge-status-completed p-2 rounded"><i class="bi bi-check2-circle fs-4"></i></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a href="./inventory/materials.php" class="text-decoration-none">
                <div class="pos-card rb-kpi-card p-3 mb-0 h-100 d-flex align-items-center justify-content-between">
                    <div>
                        <span class="rb-text-muted small d-block">Low Stock Items</span>
                        <span class="fs-4 fw-bold <?php echo $kpi_low_stock > 0 ? 'text-danger' : 'rb-text-primary'; ?>"><?php echo $kpi_low_stock; ?></span>
                    </div>
                    <div class="badge-subtle <?php echo $kpi_low_stock > 0 ? 'badge-status-cancelled' : 'badge-status-ok'; ?> p-2 rounded"><i class="bi bi-box-seam fs-4"></i></div>
                </div>
            </a>
        </div>
    <?php } ?>
</div>

<!-- Operational Quick Actions Bar -->
<div class="dashboard-actions-bar">
    <div class="d-flex align-items-center gap-2 me-auto">
        <span class="text-muted small fw-semibold text-uppercase" style="letter-spacing: 0.05em;">
            <i class="bi bi-lightning-charge text-primary me-1"></i>Quick Actions
        </span>
    </div>
    <div class="d-flex align-items-center flex-wrap gap-2">
        <?php if ($role === "admin") { ?>
            <a href="./orders/create.php" class="btn btn-primary btn-sm dashboard-action-btn">
                <i class="bi bi-plus-circle"></i>
                <span>New Order</span>
            </a>
            <a href="./expenses/create.php" class="btn btn-outline-secondary btn-sm dashboard-action-btn">
                <i class="bi bi-wallet2"></i>
                <span>Add Expense</span>
            </a>
            <a href="./purchases/create.php" class="btn btn-outline-secondary btn-sm dashboard-action-btn">
                <i class="bi bi-cart-plus"></i>
                <span>Add Purchase</span>
            </a>
            <a href="./reports/index.php" class="btn btn-outline-secondary btn-sm dashboard-action-btn">
                <i class="bi bi-bar-chart-line"></i>
                <span>View Reports</span>
            </a>
        <?php } elseif ($role === "waiter") { ?>
            <a href="./orders/create.php" class="btn btn-primary btn-sm dashboard-action-btn">
                <i class="bi bi-plus-circle"></i>
                <span>New Order</span>
            </a>
            <a href="./reservations/create.php" class="btn btn-outline-secondary btn-sm dashboard-action-btn">
                <i class="bi bi-calendar-plus"></i>
                <span>New Reservation</span>
            </a>
            <a href="./table/index.php" class="btn btn-outline-secondary btn-sm dashboard-action-btn">
                <i class="bi bi-grid-3x3-gap"></i>
                <span>Dining Tables</span>
            </a>
            <a href="./invoices/index.php" class="btn btn-outline-secondary btn-sm dashboard-action-btn">
                <i class="bi bi-receipt-cutoff"></i>
                <span>Invoices</span>
            </a>
        <?php } elseif ($role === "kitchen") { ?>
            <a href="./kitchen/index.php" class="btn btn-primary btn-sm dashboard-action-btn">
                <i class="bi bi-fire"></i>
                <span>Kitchen Display</span>
            </a>
            <a href="./inventory/materials.php" class="btn btn-outline-secondary btn-sm dashboard-action-btn">
                <i class="bi bi-box-seam"></i>
                <span>Inventory Stock</span>
            </a>
            <a href="./recipes/index.php" class="btn btn-outline-secondary btn-sm dashboard-action-btn">
                <i class="bi bi-book"></i>
                <span>Recipes Catalog</span>
            </a>
        <?php } ?>
    </div>
</div>

<!-- Role-Tailored Module Navigation -->
<?php if ($role === "admin") { ?>
    <!-- Admin View: 4 Domain Cards -->
    <div class="row g-4">
        <!-- Operations -->
        <div class="col-12 col-md-6 col-xl-3">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-play-circle me-2 text-primary"></i>Operations</span>
                    <span class="badge bg-light text-muted border">4 Modules</span>
                </div>
                <div class="pos-card-body p-2">
                    <ul class="module-nav-list">
                        <li class="module-nav-item">
                            <a href="./orders/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-receipt"></i><span>Orders</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./kitchen/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-fire"></i><span>Kitchen Display</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./table/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-grid-3x3-gap"></i><span>Dining Tables</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./reservations/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-calendar-check"></i><span>Reservations</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Management -->
        <div class="col-12 col-md-6 col-xl-3">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-sliders me-2 text-primary"></i>Management</span>
                    <span class="badge bg-light text-muted border">7 Modules</span>
                </div>
                <div class="pos-card-body p-2">
                    <ul class="module-nav-list">
                        <li class="module-nav-item">
                            <a href="./menu/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-card-list"></i><span>Menu Items</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./customers/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-people"></i><span>Customers</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./inventory/materials.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-box-seam"></i><span>Inventory Stock</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./recipes/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-book"></i><span>Recipes</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./inventory/transactions.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-arrow-left-right"></i><span>Stock Adjustments</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./suppliers/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-truck"></i><span>Suppliers</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./purchases/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-cart-check"></i><span>Purchases</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Finance & Ledgers -->
        <div class="col-12 col-md-6 col-xl-3">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-cash-coin me-2 text-primary"></i>Finance &amp; Ledgers</span>
                    <span class="badge bg-light text-muted border">3 Modules</span>
                </div>
                <div class="pos-card-body p-2">
                    <ul class="module-nav-list">
                        <li class="module-nav-item">
                            <a href="./invoices/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-receipt-cutoff"></i><span>Customer Invoices</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./payment-methods/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-credit-card"></i><span>Payment Methods</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./expenses/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-wallet2"></i><span>Expenses</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./salary/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-credit-card-2-front"></i><span>Staff Salaries</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Reports & Administration -->
        <div class="col-12 col-md-6 col-xl-3">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-graph-up me-2 text-primary"></i>Reports &amp; Admin</span>
                    <span class="badge bg-light text-muted border">2 Modules</span>
                </div>
                <div class="pos-card-body p-2">
                    <ul class="module-nav-list">
                        <li class="module-nav-item">
                            <a href="./reports/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-bar-chart-line"></i><span>Reports &amp; Analytics</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./users/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-shield-lock"></i><span>User Accounts</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

<?php } elseif ($role === "waiter") { ?>
    <!-- Waiter View: 2 Focused Cards -->
    <div class="row g-4">
        <!-- Floor & Tables -->
        <div class="col-12 col-md-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-grid-3x3-gap me-2 text-primary"></i>Floor &amp; Service Operations</span>
                    <span class="badge bg-light text-muted border">Active Floor</span>
                </div>
                <div class="pos-card-body p-2">
                    <ul class="module-nav-list">
                        <li class="module-nav-item">
                            <a href="./orders/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-receipt"></i><span>Orders &amp; POS</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./table/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-grid-3x3-gap"></i><span>Dining Tables</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./reservations/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-calendar-check"></i><span>Reservations</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Guests & Billing -->
        <div class="col-12 col-md-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-people me-2 text-primary"></i>Guests &amp; Billing</span>
                    <span class="badge bg-light text-muted border">Guest Care</span>
                </div>
                <div class="pos-card-body p-2">
                    <ul class="module-nav-list">
                        <li class="module-nav-item">
                            <a href="./customers/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-people"></i><span>Customers</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./invoices/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-receipt-cutoff"></i><span>Customer Invoices</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./menu/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-card-list"></i><span>Menu Item Reference</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

<?php } elseif ($role === "kitchen") { ?>
    <!-- Kitchen View: 2 Focused Cards -->
    <div class="row g-4">
        <!-- Live Kitchen Display -->
        <div class="col-12 col-md-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-fire me-2 text-danger"></i>Kitchen Operations</span>
                    <span class="badge bg-light text-muted border">Live Display</span>
                </div>
                <div class="pos-card-body p-2">
                    <ul class="module-nav-list">
                        <li class="module-nav-item">
                            <a href="./kitchen/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-fire text-danger"></i><span>Kitchen Display System (KDS)</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./table/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-grid-3x3-gap"></i><span>Dining Tables Reference</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Recipes & Stock Reference -->
        <div class="col-12 col-md-6">
            <div class="pos-card h-100">
                <div class="pos-card-header">
                    <span class="pos-card-title"><i class="bi bi-book me-2 text-primary"></i>Recipes &amp; Stock Reference</span>
                    <span class="badge bg-light text-muted border">Kitchen Reference</span>
                </div>
                <div class="pos-card-body p-2">
                    <ul class="module-nav-list">
                        <li class="module-nav-item">
                            <a href="./recipes/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-book"></i><span>Recipe Ingredients &amp; Instructions</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./inventory/materials.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-box-seam"></i><span>Raw Materials &amp; Stock</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                        <li class="module-nav-item">
                            <a href="./menu/index.php" class="module-nav-link">
                                <span class="nav-item-left"><i class="bi bi-card-list"></i><span>Menu Item Reference</span></span>
                                <span class="nav-item-right"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
<?php } ?>

<?php

require_once "./includes/footer.php";

?>