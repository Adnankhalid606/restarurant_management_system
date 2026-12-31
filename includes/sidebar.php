<?php
/**
 * Shared Application Sidebar Component
 * Respects existing session role: admin, waiter, kitchen
 */

require_once __DIR__ . '/helpers.php';
start_secure_session();

$role = $_SESSION["role"] ?? "";
$user_name = $_SESSION["user_name"] ?? "Staff";

if (!isset($base_path)) {
    $base_path = file_exists('./config/database.php') ? './' : '../';
}

$script_name = $_SERVER['SCRIPT_NAME'] ?? '';
$active_menu = $active_menu ?? '';

function isItemActive($key, $script_name, $active_menu) {
    // Exact script file name
    $current_file = basename($script_name);

    // Specific inventory sub-routes handling
    if ($key === 'inventory_stock') {
        $stock_files = ['materials.php', 'create-material.php', 'edit-material.php', 'delete-material.php', 'opening-valuation.php'];
        return strpos($script_name, '/inventory/') !== false && in_array($current_file, $stock_files, true);
    }

    if ($key === 'inventory_uom') {
        return strpos($script_name, '/inventory/') !== false && $current_file === 'uom.php';
    }

    if ($key === 'inventory_adjustments') {
        $adjustment_files = ['transactions.php', 'add-transaction.php'];
        return strpos($script_name, '/inventory/') !== false && in_array($current_file, $adjustment_files, true);
    }

    if ($key === 'invoices') {
        return strpos($script_name, '/invoices/') !== false || strpos($script_name, '/bills/') !== false;
    }

    if ($key === 'payment_methods') {
        return strpos($script_name, '/payment-methods/') !== false;
    }

    if (!empty($active_menu) && $active_menu === $key) {
        return true;
    }
    if ($key === 'dashboard') {
        return $current_file === 'index.php' && (strpos($script_name, '/restaurant_pos/index.php') !== false || substr_count($script_name, '/') <= 1);
    }
    return strpos($script_name, '/' . $key . '/') !== false;
}
?>

<aside class="app-sidebar" id="appSidebar" aria-label="Main Navigation">
    <a href="<?php echo $base_path; ?>index.php" class="sidebar-brand">
        <i class="bi bi-shop"></i>
        <span class="sidebar-brand-text">RestoBar POS</span>
    </a>

    <div class="sidebar-nav">
        <!-- Operations Group -->
        <div class="nav-group-title">Operations</div>
        
        <a href="<?php echo $base_path; ?>index.php" 
           class="sidebar-link <?php echo isItemActive('dashboard', $script_name, $active_menu) ? 'active' : ''; ?>">
            <i class="bi bi-speedometer2"></i>
            <span>Dashboard</span>
        </a>

        <?php if ($role === "admin" || $role === "waiter") { ?>
            <a href="<?php echo $base_path; ?>orders/index.php" 
               class="sidebar-link <?php echo isItemActive('orders', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-receipt"></i>
                <span>Orders</span>
            </a>
        <?php } ?>

        <?php if ($role === "admin" || $role === "kitchen") { ?>
            <a href="<?php echo $base_path; ?>kitchen/index.php" 
               class="sidebar-link <?php echo isItemActive('kitchen', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-fire"></i>
                <span>Kitchen Display</span>
            </a>
        <?php } ?>

        <a href="<?php echo $base_path; ?>table/index.php" 
           class="sidebar-link <?php echo isItemActive('table', $script_name, $active_menu) ? 'active' : ''; ?>">
            <i class="bi bi-grid-3x3-gap"></i>
            <span>Dining Tables</span>
        </a>

        <?php if ($role === "admin" || $role === "waiter") { ?>
            <a href="<?php echo $base_path; ?>reservations/index.php" 
               class="sidebar-link <?php echo isItemActive('reservations', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-calendar-check"></i>
                <span>Reservations</span>
            </a>
        <?php } ?>

        <!-- Management Group -->
        <div class="nav-group-title">Management</div>

        <a href="<?php echo $base_path; ?>menu/index.php" 
           class="sidebar-link <?php echo isItemActive('menu', $script_name, $active_menu) ? 'active' : ''; ?>">
            <i class="bi bi-card-list"></i>
            <span>Menu Items</span>
        </a>

        <?php if ($role === "admin" || $role === "waiter") { ?>
            <a href="<?php echo $base_path; ?>customers/index.php" 
               class="sidebar-link <?php echo isItemActive('customers', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-people"></i>
                <span>Customers</span>
            </a>
        <?php } ?>

        <?php if ($role === "admin" || $role === "kitchen") { ?>
            <a href="<?php echo $base_path; ?>inventory/materials.php" 
               class="sidebar-link <?php echo isItemActive('inventory_stock', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-box-seam"></i>
                <span>Inventory Stock</span>
            </a>

            <a href="<?php echo $base_path; ?>recipes/index.php" 
               class="sidebar-link <?php echo isItemActive('recipes', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-book"></i>
                <span>Recipes</span>
            </a>
        <?php } ?>

        <?php if ($role === "admin") { ?>
            <a href="<?php echo $base_path; ?>inventory/uom.php" 
               class="sidebar-link <?php echo isItemActive('inventory_uom', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-rulers"></i>
                <span>Units (UOM)</span>
            </a>

            <a href="<?php echo $base_path; ?>inventory/transactions.php" 
               class="sidebar-link <?php echo isItemActive('inventory_adjustments', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-arrow-left-right"></i>
                <span>Stock Adjustments</span>
            </a>

            <a href="<?php echo $base_path; ?>suppliers/index.php" 
               class="sidebar-link <?php echo isItemActive('suppliers', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-truck"></i>
                <span>Suppliers</span>
            </a>

            <a href="<?php echo $base_path; ?>purchases/index.php" 
               class="sidebar-link <?php echo isItemActive('purchases', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-cart-check"></i>
                <span>Purchases</span>
            </a>
        <?php } ?>

        <!-- Finance & Accounting Group (Admin & Waiter for Invoices) -->
        <?php if ($role === "admin" || $role === "waiter") { ?>
            <div class="nav-group-title">Finance &amp; Ledgers</div>

            <a href="<?php echo $base_path; ?>invoices/index.php" 
               class="sidebar-link <?php echo isItemActive('invoices', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-receipt-cutoff"></i>
                <span>Invoices</span>
            </a>

            <a href="<?php echo $base_path; ?>shifts/index.php"
               class="sidebar-link <?php echo isItemActive('shifts', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-cash-stack"></i>
                <span>Cash Shift</span>
            </a>
        <?php } ?>

        <?php if ($role === "admin") { ?>
            <a href="<?php echo $base_path; ?>payment-methods/index.php" 
               class="sidebar-link <?php echo isItemActive('payment_methods', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-credit-card"></i>
                <span>Payment Methods</span>
            </a>

            <a href="<?php echo $base_path; ?>expenses/index.php" 
               class="sidebar-link <?php echo isItemActive('expenses', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-wallet2"></i>
                <span>Expenses</span>
            </a>

            <a href="<?php echo $base_path; ?>salary/index.php" 
               class="sidebar-link <?php echo isItemActive('salary', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-credit-card-2-front"></i>
                <span>Salaries</span>
            </a>
        <?php } ?>

        <!-- Reports Hub (Admin Only) -->
        <?php if ($role === "admin") { ?>
            <div class="nav-group-title">Reports</div>
            <a href="<?php echo $base_path; ?>reports/index.php" 
               class="sidebar-link <?php echo isItemActive('reports', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-bar-chart-line"></i>
                <span>Reports &amp; Analytics</span>
            </a>
        <?php } ?>

        <!-- Administration (Admin Only) -->
        <?php if ($role === "admin") { ?>
            <div class="nav-group-title">Administration</div>
            <a href="<?php echo $base_path; ?>users/index.php" 
               class="sidebar-link <?php echo isItemActive('users', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-shield-lock"></i>
                <span>User Accounts</span>
            </a>

            <a href="<?php echo $base_path; ?>activity/index.php"
               class="sidebar-link <?php echo isItemActive('activity', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-clock-history"></i>
                <span>Activity Log</span>
            </a>

            <a href="<?php echo $base_path; ?>settings/index.php"
               class="sidebar-link <?php echo isItemActive('settings', $script_name, $active_menu) ? 'active' : ''; ?>">
                <i class="bi bi-percent"></i>
                <span>Tax Settings</span>
            </a>
        <?php } ?>
    </div>

    <!-- User Profile Footer -->
    <div class="sidebar-user d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center">
            <i class="bi bi-person-circle fs-4 me-2 text-warning sidebar-user-avatar"></i>
            <div class="sidebar-user-info">
                <div class="fw-semibold text-white text-truncate" style="max-width: 120px;">
                    <?php echo htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8'); ?>
                </div>
                <small class="text-secondary text-capitalize">
                    <?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?>
                </small>
            </div>
        </div>
        <form method="POST" action="<?php echo $base_path; ?>auth/logout.php" class="d-inline m-0 p-0">
            <?php echo csrf_field(); ?>
            <button type="submit" class="btn btn-sm btn-outline-light border-0 p-1" title="Sign Out" aria-label="Sign Out">
                <i class="bi bi-box-arrow-right fs-5"></i>
            </button>
        </form>
    </div>
</aside>

<!-- Backdrop overlay for mobile viewport -->
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
