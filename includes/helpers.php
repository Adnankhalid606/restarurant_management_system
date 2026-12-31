<?php

date_default_timezone_set('Asia/Karachi');

const MIN_PASSWORD_LENGTH = 8;

// No page expects a list in the URL, so links like ?q[]=1 are treated as if the value was missing
$_GET = array_filter($_GET, 'is_string');

/** True only for a real calendar date written as YYYY-MM-DD. */
function is_valid_date(string $value): bool
{
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

/** True for HH:MM or HH:MM:SS (24-hour). */
function is_valid_time(string $value): bool
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value) === 1;
}
if (!function_exists('formatDate')) {
    /**
     * Format a date value to standard presentation format: "Sep 28, 2026"
     *
     * @param string|int|null $datetime Date string, timestamp, or null
     * @param string $fallback Fallback string if date is empty or invalid
     * @return string
     */
    function formatDate($datetime, $fallback = '-') {
        if (empty($datetime) || $datetime === '0000-00-00' || $datetime === '0000-00-00 00:00:00') {
            return $fallback;
        }
        $ts = is_numeric($datetime) ? (int)$datetime : strtotime($datetime);
        if (!$ts || $ts <= 0) {
            return $fallback;
        }
        return date('M d, Y', $ts);
    }
}

if (!function_exists('formatDateTime')) {
    /**
     * Format a timestamp to standard presentation format: "Sep 28, 2026 at 12:33 AM"
     * Concatenates the literal word "at" in PHP to prevent token collision in date().
     *
     * @param string|int|null $datetime Date/time string, timestamp, or null
     * @param string $fallback Fallback string if timestamp is empty or invalid
     * @return string
     */
    function formatDateTime($datetime, $fallback = '-') {
        if (empty($datetime) || $datetime === '0000-00-00' || $datetime === '0000-00-00 00:00:00') {
            return $fallback;
        }
        $ts = is_numeric($datetime) ? (int)$datetime : strtotime($datetime);
        if (!$ts || $ts <= 0) {
            return $fallback;
        }
        return date('M d, Y', $ts) . ' at ' . date('h:i A', $ts);
    }
}

if (!function_exists('formatTime')) {
    /**
     * Format a time value to standard presentation format: "12:33 AM"
     *
     * @param string|int|null $time Time or datetime string, timestamp, or null
     * @param string $fallback Fallback string if time is empty or invalid
     * @return string
     */
    function formatTime($time, $fallback = '-') {
        if (empty($time) || $time === '00:00:00') {
            // Note: 00:00:00 could be midnight or unset, but in POS context time fields default empty
            if ($time === '00:00:00') {
                return date('h:i A', strtotime('00:00:00'));
            }
            return $fallback;
        }
        $ts = is_numeric($time) ? (int)$time : strtotime($time);
        if (!$ts) {
            return $fallback;
        }
        return date('h:i A', $ts);
    }
}

if (!function_exists('start_secure_session')) {
    /**
     * Start or resume a session with secure cookie parameters.
     * Prevents duplicate session initialization and sets HttpOnly, SameSite, and Secure flags.
     */
    function start_secure_session() {
        if (session_status() === PHP_SESSION_NONE) {
            if (!headers_sent()) {
                $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
                    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

                $current_params = session_get_cookie_params();

                session_set_cookie_params([
                    'lifetime' => $current_params['lifetime'] ?? 0,
                    'path' => $current_params['path'] ?? '/',
                    'domain' => $current_params['domain'] ?? '',
                    'secure' => $is_https,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
            }
            ini_set('session.use_strict_mode', '1'); // never accept a session id the server did not create
            session_start();
        }
    }
}

if (!function_exists('get_app_base_path')) {
    /**
     * Determine the web application root path (e.g. "/restaurant_pos/") dynamically.
     * Works seamlessly regardless of host subdirectory, virtual host, or nested request URL.
     *
     * @return string Normalized root URI with trailing slash (e.g. "/restaurant_pos/")
     */
    function get_app_base_path() {
        $project_root = str_replace('\\', '/', dirname(__DIR__));
        $doc_root = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');

        if (!empty($doc_root) && strpos($project_root, $doc_root) === 0) {
            $relative = substr($project_root, strlen($doc_root));
            return '/' . trim($relative, '/') . '/';
        }

        // Fallback using script path deduction
        $script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $app_dir = preg_replace('#/(auth|bills|invoices|payment-methods|customers|customer-ledger|expenses|inventory|kitchen|menu|orders|purchases|recipes|reports|reservations|activity|salary|settings|shifts|supplier-ledger|suppliers|table|users)(/.*)?$#i', '', $script_dir);
        return '/' . trim($app_dir, '/') . '/';
    }
}

if (!function_exists('get_login_url')) {
    /**
     * Return absolute path to login page with optional query parameters.
     *
     * @param array $params Optional query key-value pairs
     * @return string
     */
    function get_login_url(array $params = []) {
        $base = get_app_base_path();
        $url = rtrim($base, '/') . '/auth/login.php';
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        return $url;
    }
}

if (!function_exists('csrf_token')) {
    /**
     * Generate or return existing cryptographically secure CSRF token.
     *
     * @return string 64-character hexadecimal token string
     */
    function csrf_token() {
        start_secure_session();
        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token']) || strlen($_SESSION['_csrf_token']) !== 64) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    /**
     * Generate an HTML hidden input tag containing the CSRF token.
     *
     * @return string Escaped HTML input element
     */
    function csrf_field() {
        $token = csrf_token();
        return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">'
            . '<input type="hidden" name="_form_id" value="' . bin2hex(random_bytes(8)) . '">';
    }
}

if (!function_exists('verify_csrf_token')) {
    /**
     * Validate the CSRF token from POST body or X-CSRF-Token request header using hash_equals().
     * Rejects missing, malformed, or query-string tokens.
     *
     * @return bool True if valid token, false otherwise
     */
    function verify_csrf_token() {
        start_secure_session();

        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            return false;
        }

        $session_token = $_SESSION['_csrf_token'];
        $submitted_token = '';

        // Check POST parameter
        if (isset($_POST['_csrf_token']) && is_string($_POST['_csrf_token'])) {
            $submitted_token = trim($_POST['_csrf_token']);
        }

        // Check HTTP headers (X-CSRF-Token)
        if ($submitted_token === '') {
            $header_token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (is_string($header_token)) {
                $submitted_token = trim($header_token);
            }
        }

        // Check JSON input if content type is JSON
        if ($submitted_token === '') {
            $content_type = $_SERVER['CONTENT_TYPE'] ?? '';
            if (strpos($content_type, 'application/json') !== false) {
                $raw_input = file_get_contents('php://input');
                if (!empty($raw_input)) {
                    $json_data = json_decode($raw_input, true);
                    if (is_array($json_data) && isset($json_data['_csrf_token']) && is_string($json_data['_csrf_token'])) {
                        $submitted_token = trim($json_data['_csrf_token']);
                    }
                }
            }
        }

        if ($submitted_token === '' || strlen($submitted_token) !== 64) {
            return false;
        }

        return hash_equals($session_token, $submitted_token);
    }
}

/**
 * If this exact form was already saved (double click, page refresh), show the first result
 * again instead of saving a second record. Call after the CSRF check on pages that create records.
 */
function stop_duplicate_submit(): void
{
    $form_id = $_POST['_form_id'] ?? '';
    if (is_string($form_id) && isset($_SESSION['_saved_forms'][$form_id])) {
        $_SESSION['flash_warning'] = 'This form was already submitted, so it was not saved a second time.';
        header('Location: ' . $_SESSION['_saved_forms'][$form_id]);
        exit;
    }
}

/** Remember that this form was saved, then go to the result page. */
function finish_form(string $location): void
{
    $form_id = $_POST['_form_id'] ?? '';
    if (is_string($form_id) && $form_id !== '') {
        $_SESSION['_saved_forms'][$form_id] = $location;
        $_SESSION['_saved_forms'] = array_slice($_SESSION['_saved_forms'], -50, null, true);
    }
    header('Location: ' . $location);
    exit;
}

/** Keep who did what, when and why. Call inside the same transaction as the change itself. */
function log_activity(mysqli $conn, string $action, string $entity, ?int $entity_id, string $details = ''): void
{
    $user_id = (int) ($_SESSION['user_id'] ?? 0) ?: null;
    $user_name = (string) ($_SESSION['user_name'] ?? 'System');
    $details = mb_substr($details, 0, 500);
    $stmt = mysqli_prepare($conn, "INSERT INTO audit_log (user_id, user_name, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "isssis", $user_id, $user_name, $action, $entity, $entity_id, $details);
    mysqli_stmt_execute($stmt);
}

/** True when this is the only active admin left. Call inside a transaction; it locks the admin accounts. */
function is_last_active_admin(mysqli $conn, int $user_id): bool
{
    $admins = mysqli_fetch_all(mysqli_query($conn, "SELECT id FROM users WHERE role = 'admin' AND is_active = 1 FOR UPDATE"), MYSQLI_ASSOC);
    return array_map('intval', array_column($admins, 'id')) === [$user_id];
}

/** Changes with the password, so every other signed-in session of the user ends when it is changed. */
function password_mark(string $password_hash): string
{
    return hash('sha256', $password_hash);
}

/** True for a real date that is not after today. */
function is_past_or_today(string $date): bool
{
    return is_valid_date($date) && $date <= date('Y-m-d');
}

function get_setting(mysqli $conn, string $name, string $default = ''): string
{
    $stmt = mysqli_prepare($conn, "SELECT value FROM app_settings WHERE name = ?");
    mysqli_stmt_bind_param($stmt, "s", $name);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["value"] ?? $default;
}

/** Percentage of an amount, calculated in whole paisa so rounding is always exact. */
function percentage_of(float $amount, float $percent): float
{
    $paisa = (int) round($amount * 100);
    $hundredths = (int) round($percent * 100);
    return (intdiv($paisa, 10000) * $hundredths + intdiv($paisa % 10000 * $hundredths + 5000, 10000)) / 100;
}

/** Reason typed by the user for a cancellation or deletion; empty string when it is missing or too short. */
function posted_reason(string $key = 'reason'): string
{
    $reason = $_POST[$key] ?? '';
    $reason = is_string($reason) ? mb_substr(trim($reason), 0, 255) : '';
    return mb_strlen($reason) >= 3 ? $reason : '';
}

/** Report date from the URL; anything that is not a real date falls back to the default. */
function report_date(string $key, string $default): string
{
    $value = trim($_GET[$key] ?? '');
    return is_valid_date($value) ? $value : $default;
}

if (!function_exists('csrf_failure_response')) {
    /**
     * Terminate execution with HTTP 403 upon CSRF validation failure.
     * Returns JSON for AJAX requests or a user-friendly error screen for standard POST forms.
     */
    function csrf_failure_response() {
        http_response_code(403);

        $is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
            || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false);

        if ($is_ajax) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => false,
                'message' => 'CSRF token validation failed. Please refresh the page and try again.'
            ]);
            exit;
        }

        header('Content-Type: text/html; charset=UTF-8');
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>403 - Request Verification Failed</title>
            <style>
                body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f8fafc; color: #1e293b; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 1.5rem; }
                .card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; max-width: 480px; width: 100%; padding: 2rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); text-align: center; }
                .icon { width: 56px; height: 56px; line-height: 56px; border-radius: 50%; background: #fee2e2; color: #dc2626; font-size: 1.75rem; font-weight: bold; margin: 0 auto 1.25rem; display: flex; align-items: center; justify-content: center; }
                h1 { font-size: 1.25rem; margin-bottom: 0.75rem; color: #0f172a; }
                p { font-size: 0.925rem; color: #64748b; line-height: 1.5; margin-bottom: 1.5rem; }
                .btn { display: inline-block; background: #0284c7; color: #ffffff; text-decoration: none; padding: 0.625rem 1.25rem; border-radius: 0.5rem; font-weight: 500; font-size: 0.875rem; }
                .btn:hover { background: #0369a1; }
            </style>
        </head>
        <body>
            <div class="card">
                <div class="icon">!</div>
                <h1>Security Verification Failed</h1>
                <p>Your form submission could not be verified because the security token was missing, expired, or invalid. Please return to the previous page, refresh, and submit again.</p>
                <a href="javascript:history.back()" class="btn">Return to Previous Page</a>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

if (!function_exists('validateMaterialQuantity')) {
    /**
     * Centralized UOM quantity validator for raw materials.
     * Enforces database-driven UOM decimal policy, non-negativity, and scalar numeric boundaries.
     *
     * @param mysqli $conn Active database connection
     * @param int $raw_material_id Target raw material ID
     * @param mixed $quantity Submitted quantity (raw string, float, or int)
     * @param string $operationContext Name of context for error messaging (e.g. 'Purchase', 'Recipe')
     * @return array ['valid' => bool, 'quantity' => float, 'error' => string, 'material' => array|null]
     */
    function validateMaterialQuantity($conn, $raw_material_id, $quantity, $operationContext = 'Quantity') {
        $mat_id = (int) $raw_material_id;
        if ($mat_id <= 0) {
            return [
                'valid' => false,
                'quantity' => 0.0,
                'error' => "Invalid raw material identifier.",
                'material' => null
            ];
        }

        if (!is_numeric($quantity)) {
            return [
                'valid' => false,
                'quantity' => 0.0,
                'error' => "$operationContext must be a valid numeric quantity.",
                'material' => null
            ];
        }

        $qty_float = (float) $quantity;
        if ($qty_float <= 0) {
            return [
                'valid' => false,
                'quantity' => $qty_float,
                'error' => "$operationContext must be strictly greater than zero.",
                'material' => null
            ];
        }

        // Fetch material with joined UOM configuration
        $stmt = mysqli_prepare($conn, "
            SELECT rm.id, rm.name, rm.unit_id, rm.current_stock, uom.name AS uom_name, uom.symbol AS uom_symbol, uom.allow_decimal, uom.status AS uom_status
            FROM raw_materials rm
            LEFT JOIN units_of_measure uom ON rm.unit_id = uom.id
            WHERE rm.id = ?
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "i", $mat_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $mat = mysqli_fetch_assoc($res);

        if (!$mat) {
            return [
                'valid' => false,
                'quantity' => $qty_float,
                'error' => "Selected raw material #$mat_id does not exist.",
                'material' => null
            ];
        }

        $allow_decimal = (int) ($mat['allow_decimal'] ?? 1);
        $uom_name = $mat['uom_name'] ?? 'Unit';
        $uom_symbol = $mat['uom_symbol'] ?? '';

        // If whole-number UOM (allow_decimal = 0), reject fractional values
        if ($allow_decimal === 0) {
            $qty_str = (string) $quantity;
            $has_fraction = false;

            if (strpos($qty_str, '.') !== false) {
                $parts = explode('.', $qty_str);
                $fractional_part = rtrim($parts[1] ?? '', '0');
                if ($fractional_part !== '') {
                    $has_fraction = true;
                }
            } else {
                $has_fraction = (floor($qty_float) != $qty_float);
            }

            if ($has_fraction) {
                return [
                    'valid' => false,
                    'quantity' => $qty_float,
                    'error' => "Fractional quantities are not allowed for $uom_name" . ($uom_symbol ? " ($uom_symbol)" : "") . ". Please enter a whole number.",
                    'material' => $mat
                ];
            }

            // Integer normalized
            $qty_float = (float) round($qty_float);
        } elseif (abs($qty_float - round($qty_float, 3)) > 1e-9) {
            // Stock is kept with 3 decimal places; anything finer would be saved as a different amount
            return [
                'valid' => false,
                'quantity' => $qty_float,
                'error' => "$operationContext can have at most 3 decimal places (smallest amount 0.001).",
                'material' => $mat
            ];
        }

        return [
            'valid' => true,
            'quantity' => $qty_float,
            'error' => '',
            'material' => $mat
        ];
    }
}

if (!function_exists('formatQuantityUom')) {
    /**
     * Format a quantity string cleanly according to whether it has decimals or whole-number UOM.
     * E.g. 12.000 with allow_decimal=0 -> "12", 2.500 with allow_decimal=1 -> "2.5" or "2.500"
     *
     * @param float|int|string $qty Quantity value
     * @param int|bool $allow_decimal Whether unit allows decimals
     * @param int $decimals Maximum decimals to display (default 3)
     * @return string
     */
    function formatQuantityUom($qty, $allow_decimal = 1, $decimals = 3) {
        $val = (float) $qty;
        if ((int)$allow_decimal === 0 || floor($val) == $val) {
            return number_format($val, 0);
        }
        $formatted = number_format($val, $decimals);
        return rtrim(rtrim($formatted, '0'), '.');
    }
}

if (!function_exists('ensureOrderInvoice')) {
    /**
     * Ensure an invoice exists for an order that has reached 'ready' or 'completed' status.
     * Idempotent and concurrency-safe: returns existing invoice if already present.
     *
     * @param mysqli $conn
     * @param int $order_id
     * @return array|null Returns the invoice associative array or null if order not eligible
     */
    function ensureOrderInvoice($conn, $order_id) {
        $order_id = (int) $order_id;
        if ($order_id <= 0) {
            return null;
        }

        // 1. Check if invoice already exists
        $chk_stmt = mysqli_prepare($conn, "SELECT id, order_id, invoice_number, subtotal, discount, tax_type, tax_input, tax, total_amount, payment_status, created_at FROM bills WHERE order_id = ? LIMIT 1");
        if (!$chk_stmt) {
            throw new Exception("Database prepare error: " . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($chk_stmt, "i", $order_id);
        mysqli_stmt_execute($chk_stmt);
        $res = mysqli_stmt_get_result($chk_stmt);
        $existing = mysqli_fetch_assoc($res);
        if ($existing) {
            if (empty($existing['invoice_number'])) {
                $existing['invoice_number'] = 'INV-' . str_pad($existing['id'], 5, '0', STR_PAD_LEFT);
            }
            return $existing;
        }

        // 2. Verify order status is eligible ('ready' or 'completed')
        $ord_stmt = mysqli_prepare($conn, "SELECT id, status, payment_status, total_amount FROM orders WHERE id = ? LIMIT 1");
        if (!$ord_stmt) {
            throw new Exception("Database prepare error: " . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($ord_stmt, "i", $order_id);
        mysqli_stmt_execute($ord_stmt);
        $ord_res = mysqli_stmt_get_result($ord_stmt);
        $order = mysqli_fetch_assoc($ord_res);

        if (!$order || !in_array($order["status"], ["ready", "completed"], true)) {
            return null;
        }

        // 3. Compute accurate subtotal from order items
        $items_stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(subtotal), 0) AS subtotal FROM order_items WHERE order_id = ?");
        if (!$items_stmt) {
            throw new Exception("Database prepare error: " . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($items_stmt, "i", $order_id);
        mysqli_stmt_execute($items_stmt);
        $items_res = mysqli_stmt_get_result($items_stmt);
        $items_row = mysqli_fetch_assoc($items_res);
        $items_subtotal = (float) $items_row["subtotal"];

        $subtotal = round($items_subtotal > 0 ? $items_subtotal : (float) $order["total_amount"], 2);

        // 4. New invoices get the tax rate set by the admin; a discount can be added with the first payment
        $discount = 0.00;
        $tax_type = "percentage";
        $tax_input = (float) get_setting($conn, "tax_rate", "0");
        $tax = percentage_of($subtotal, $tax_input);
        $total_amount = round($subtotal + $tax, 2);
        $payment_status = "unpaid";

        // 5. Insert invoice record
        $ins_sql = "INSERT INTO bills 
                    (order_id, invoice_number, subtotal, discount, tax_type, tax_input, tax, total_amount, payment_status, created_at)
                    VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, NOW())";
        $ins_stmt = mysqli_prepare($conn, $ins_sql);
        if (!$ins_stmt) {
            throw new Exception("Database prepare error: " . mysqli_error($conn));
        }
        mysqli_stmt_bind_param($ins_stmt, "iddsddds", $order_id, $subtotal, $discount, $tax_type, $tax_input, $tax, $total_amount, $payment_status);

        if (!mysqli_stmt_execute($ins_stmt)) {
            // Check if duplicate order_id (race condition safely caught)
            $chk_again = mysqli_prepare($conn, "SELECT id, order_id, invoice_number, subtotal, discount, tax_type, tax_input, tax, total_amount, payment_status, created_at FROM bills WHERE order_id = ? LIMIT 1");
            mysqli_stmt_bind_param($chk_again, "i", $order_id);
            mysqli_stmt_execute($chk_again);
            $dup_res = mysqli_stmt_get_result($chk_again);
            $dup_invoice = mysqli_fetch_assoc($dup_res);
            if ($dup_invoice) {
                if (empty($dup_invoice['invoice_number'])) {
                    $dup_invoice['invoice_number'] = 'INV-' . str_pad($dup_invoice['id'], 5, '0', STR_PAD_LEFT);
                }
                return $dup_invoice;
            }
            throw new Exception("Automatic invoice generation failed for Order #$order_id: " . mysqli_error($conn));
        }

        $bill_id = mysqli_insert_id($conn);
        $invoice_number = 'INV-' . str_pad($bill_id, 5, '0', STR_PAD_LEFT);

        $upd_stmt = mysqli_prepare($conn, "UPDATE bills SET invoice_number = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd_stmt, "si", $invoice_number, $bill_id);
        mysqli_stmt_execute($upd_stmt);

        return [
            'id' => $bill_id,
            'order_id' => $order_id,
            'invoice_number' => $invoice_number,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax_type' => $tax_type,
            'tax_input' => $tax_input,
            'tax' => $tax,
            'total_amount' => $total_amount,
            'payment_status' => $payment_status,
            'created_at' => date('Y-m-d H:i:s')
        ];
    }
}

if (!function_exists('get_inventory_adjustment_reasons')) {
    /**
     * Return allowed adjustment reason categories grouped by direction or for a specific direction.
     */
    function get_inventory_adjustment_reasons(?string $type = null): array
    {
        $reasons = [
            'adjustment_in' => [
                'count_surplus'   => 'Physical Count Surplus',
                'return_to_stock' => 'Returned to Stock',
                'correction'      => 'Inventory Correction',
            ],
            'adjustment_out' => [
                'wastage'        => 'Wastage / Spoilage',
                'damage'         => 'Damage / Breakage',
                'theft_loss'     => 'Theft / Shrinkage Loss',
                'count_shortage' => 'Physical Count Shortage',
                'correction'     => 'Inventory Correction',
            ],
        ];

        if ($type !== null) {
            return $reasons[$type] ?? [];
        }

        return $reasons;
    }
}

if (!function_exists('get_inventory_wastage_reasons')) {
    /**
     * Adjustment reasons shown as wastage on the Accrual P&L. All other corrections are shown as stock differences.
     */
    function get_inventory_wastage_reasons(): array
    {
        return ['wastage', 'damage', 'theft_loss'];
    }
}

if (!function_exists('get_inventory_adjustment_reason_label')) {
    /**
     * Resolve a human-readable label for a stored adjustment_reason code.
     */
    function get_inventory_adjustment_reason_label(?string $reason): string
    {
        if ($reason === null || $reason === '') {
            return '';
        }
        $all = get_inventory_adjustment_reasons();
        foreach ($all as $group) {
            if (isset($group[$reason])) {
                return $group[$reason];
            }
        }
        return ucwords(str_replace('_', ' ', $reason));
    }
}

if (!function_exists('create_raw_material_with_opening_stock')) {
    /**
     * Create a raw material and, when opening stock > 0, log an opening_balance transaction atomically.
     */
    function create_raw_material_with_opening_stock(
        mysqli $conn,
        string $name,
        int $unit_id,
        string $current_stock_raw,
        string $minimum_stock_raw,
        int $acting_user_id,
        string $opening_cost_raw = ""
    ): array {
        $name = trim($name);
        $current_stock_raw = trim($current_stock_raw);
        $minimum_stock_raw = trim($minimum_stock_raw);

        if ($name === '') {
            return ['success' => false, 'material_id' => 0, 'error' => 'Material name is required.'];
        }
        if ($unit_id <= 0) {
            return ['success' => false, 'material_id' => 0, 'error' => 'Please select a valid unit of measure.'];
        }

        $uom_stmt = mysqli_prepare($conn, "SELECT id, name, symbol, allow_decimal, status FROM units_of_measure WHERE id = ?");
        mysqli_stmt_bind_param($uom_stmt, "i", $unit_id);
        mysqli_stmt_execute($uom_stmt);
        $uom = mysqli_fetch_assoc(mysqli_stmt_get_result($uom_stmt));
        mysqli_stmt_close($uom_stmt);

        if (!$uom || $uom["status"] !== "active") {
            return ['success' => false, 'material_id' => 0, 'error' => 'Selected unit of measure is inactive or invalid.'];
        }

        $allow_decimal = (int) $uom["allow_decimal"];
        $unit_symbol = $uom["symbol"];

        if (!is_numeric($current_stock_raw) || (float) $current_stock_raw < 0) {
            return ['success' => false, 'material_id' => 0, 'error' => 'Opening stock must be a non-negative number.'];
        }
        if ($allow_decimal === 0 && (strpos($current_stock_raw, '.') !== false && rtrim(explode('.', $current_stock_raw)[1], '0') !== '')) {
            return [
                'success' => false,
                'material_id' => 0,
                'error' => "Fractional quantities are not allowed for " . htmlspecialchars($uom["name"], ENT_QUOTES, 'UTF-8') . " ($unit_symbol). Please enter a whole number."
            ];
        }
        if (!is_numeric($minimum_stock_raw) || (float) $minimum_stock_raw < 0) {
            return ['success' => false, 'material_id' => 0, 'error' => 'Minimum stock threshold must be a non-negative number.'];
        }
        if ($allow_decimal === 0 && (strpos($minimum_stock_raw, '.') !== false && rtrim(explode('.', $minimum_stock_raw)[1], '0') !== '')) {
            return [
                'success' => false,
                'material_id' => 0,
                'error' => "Fractional quantities are not allowed for minimum stock threshold for " . htmlspecialchars($uom["name"], ENT_QUOTES, 'UTF-8') . " ($unit_symbol)."
            ];
        }

        $current_stock = (float) $current_stock_raw;
        $minimum_stock = (float) $minimum_stock_raw;
        if (abs($current_stock - round($current_stock, 3)) > 1e-9 || abs($minimum_stock - round($minimum_stock, 3)) > 1e-9) {
            return ['success' => false, 'material_id' => 0, 'error' => 'Stock quantities can have at most 3 decimal places.'];
        }
        $created_by = ($acting_user_id > 0) ? $acting_user_id : null;

        // Opening stock without a cost would understate food cost and overstate profit
        $opening_cost = 0.0;
        if ($current_stock > 0) {
            $opening_cost_raw = trim($opening_cost_raw);
            if (!preg_match('/^\d{1,8}(\.\d{1,4})?$/', $opening_cost_raw) || (float) $opening_cost_raw <= 0) {
                return ['success' => false, 'material_id' => 0, 'error' => 'Please enter the cost per unit of the opening stock (greater than zero).'];
            }
            $opening_cost = (float) $opening_cost_raw;
        }
        $opening_total = round($current_stock * $opening_cost, 2);

        mysqli_begin_transaction($conn);
        try {
            $sql = "INSERT INTO raw_materials (name, unit, unit_id, current_stock, minimum_stock, current_unit_cost) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = mysqli_prepare($conn, $sql);
            if (!$stmt) {
                throw new Exception("Failed to prepare raw material insert: " . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmt, "ssiddd", $name, $unit_symbol, $unit_id, $current_stock, $minimum_stock, $opening_cost);
            if (!mysqli_stmt_execute($stmt)) {
                $err = mysqli_error($conn);
                mysqli_stmt_close($stmt);
                throw new Exception("Failed to create raw material: " . $err);
            }
            $material_id = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            if ($current_stock > 0) {
                $tx_sql = "INSERT INTO inventory_transactions
                           (raw_material_id, type, quantity, unit_cost, total_cost, reference_type, reference_id, created_by, notes)
                           VALUES (?, 'opening_balance', ?, ?, ?, 'raw_material', ?, ?, 'Opening stock recorded on material creation')";
                $tx_stmt = mysqli_prepare($conn, $tx_sql);
                if (!$tx_stmt) {
                    throw new Exception("Failed to prepare opening balance transaction: " . mysqli_error($conn));
                }
                mysqli_stmt_bind_param($tx_stmt, "idddii", $material_id, $current_stock, $opening_cost, $opening_total, $material_id, $created_by);
                if (!mysqli_stmt_execute($tx_stmt)) {
                    $err = mysqli_error($conn);
                    mysqli_stmt_close($tx_stmt);
                    throw new Exception("Failed to record opening balance transaction: " . $err);
                }
                mysqli_stmt_close($tx_stmt);
            }

            log_activity($conn, 'created', 'raw material', $material_id, "$name, opening stock " . formatQuantityUom($current_stock) . " $unit_symbol");
            mysqli_commit($conn);
            return ['success' => true, 'material_id' => $material_id, 'error' => ''];
        } catch (Exception $e) {
            mysqli_rollback($conn);
            return ['success' => false, 'material_id' => 0, 'error' => $e->getMessage()];
        }
    }
}

if (!function_exists('record_inventory_adjustment')) {
    /**
     * Record a manual inventory adjustment (adjustment_in or adjustment_out only) with reason category.
     */
    function record_inventory_adjustment(
        mysqli $conn,
        int $raw_material_id,
        string $type,
        string $adjustment_reason,
        string $quantity_raw,
        string $notes,
        int $acting_user_id
    ): array {
        $type = trim($type);
        $adjustment_reason = trim($adjustment_reason);
        $notes = trim($notes);

        if ($raw_material_id <= 0) {
            return ['success' => false, 'transaction_id' => 0, 'error' => 'Please select a valid raw material.'];
        }

        if ($type === 'purchase') {
            return [
                'success' => false,
                'transaction_id' => 0,
                'error' => 'Manual purchase entries are not allowed here. Please record supplier purchases through Purchases.'
            ];
        }

        if (!in_array($type, ['adjustment_in', 'adjustment_out'], true)) {
            return ['success' => false, 'transaction_id' => 0, 'error' => 'Invalid adjustment type selected.'];
        }

        $allowed_reasons = get_inventory_adjustment_reasons($type);
        if ($adjustment_reason === '' || !array_key_exists($adjustment_reason, $allowed_reasons)) {
            return ['success' => false, 'transaction_id' => 0, 'error' => 'Please select a valid adjustment reason for the chosen direction.'];
        }

        $uom_check = validateMaterialQuantity($conn, $raw_material_id, $quantity_raw, "Transaction quantity");
        if (!$uom_check["valid"]) {
            return ['success' => false, 'transaction_id' => 0, 'error' => $uom_check["error"]];
        }

        $quantity = (float) $uom_check["quantity"];
        $created_by = ($acting_user_id > 0) ? $acting_user_id : null;

        mysqli_begin_transaction($conn);
        try {
            $mat_stmt = mysqli_prepare($conn, "
                SELECT rm.id, rm.name, rm.unit, rm.current_stock, rm.current_unit_cost, uom.allow_decimal
                FROM raw_materials rm
                LEFT JOIN units_of_measure uom ON rm.unit_id = uom.id
                WHERE rm.id = ?
                FOR UPDATE
            ");
            mysqli_stmt_bind_param($mat_stmt, "i", $raw_material_id);
            mysqli_stmt_execute($mat_stmt);
            $material = mysqli_fetch_assoc(mysqli_stmt_get_result($mat_stmt));
            mysqli_stmt_close($mat_stmt);

            if (!$material) {
                throw new Exception("Selected raw material does not exist.");
            }

            $allow_decimal = (int) ($material["allow_decimal"] ?? 1);
            if ($allow_decimal === 0 && floor($quantity) != $quantity) {
                throw new Exception("Fractional quantities are not allowed for " . $material["name"] . " (" . $material["unit"] . "). Please enter a whole number.");
            }

            $current_stock = (float) $material["current_stock"];
            $unit_cost = (float) ($material["current_unit_cost"] ?? 0);
            $total_cost = round($quantity * $unit_cost, 2);

            if ($type === "adjustment_out" && $quantity > $current_stock) {
                throw new Exception("Insufficient stock available. Current stock of " . $material["name"] . " is " . number_format($current_stock, 3) . " " . $material["unit"] . ".");
            }

            $final_notes = ($notes !== '') ? $notes : $allowed_reasons[$adjustment_reason];

            $tx_sql = "INSERT INTO inventory_transactions
                       (raw_material_id, type, quantity, unit_cost, total_cost, created_by, notes, adjustment_reason)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $tx_stmt = mysqli_prepare($conn, $tx_sql);
            if (!$tx_stmt) {
                throw new Exception("Failed to prepare inventory transaction: " . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($tx_stmt, "isdddiss", $raw_material_id, $type, $quantity, $unit_cost, $total_cost, $created_by, $final_notes, $adjustment_reason);
            if (!mysqli_stmt_execute($tx_stmt)) {
                $err = mysqli_error($conn);
                mysqli_stmt_close($tx_stmt);
                throw new Exception("Failed to create inventory transaction: " . $err);
            }
            $tx_id = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($tx_stmt);

            if ($type === "adjustment_in") {
                $upd_sql = "UPDATE raw_materials SET current_stock = current_stock + ? WHERE id = ?";
                $upd_stmt = mysqli_prepare($conn, $upd_sql);
                mysqli_stmt_bind_param($upd_stmt, "di", $quantity, $raw_material_id);
            } else {
                $upd_sql = "UPDATE raw_materials SET current_stock = current_stock - ? WHERE id = ? AND current_stock >= ?";
                $upd_stmt = mysqli_prepare($conn, $upd_sql);
                mysqli_stmt_bind_param($upd_stmt, "did", $quantity, $raw_material_id, $quantity);
            }

            if (!mysqli_stmt_execute($upd_stmt) || mysqli_stmt_affected_rows($upd_stmt) !== 1) {
                mysqli_stmt_close($upd_stmt);
                throw new Exception("Failed to update inventory stock balance.");
            }
            mysqli_stmt_close($upd_stmt);

            mysqli_commit($conn);
            return ['success' => true, 'transaction_id' => $tx_id, 'error' => ''];
        } catch (Exception $e) {
            mysqli_rollback($conn);
            return ['success' => false, 'transaction_id' => 0, 'error' => $e->getMessage()];
        }
    }
}

if (!function_exists('get_linked_reservation_counts')) {
    /**
     * Count reservations that the database would cascade-delete with a dining table or customer.
     *
     * @param string $column 'table_id' or 'customer_id'
     * @return array Map of table/customer id => ['total' => int, 'upcoming' => int]
     */
    function get_linked_reservation_counts(mysqli $conn, string $column): array
    {
        if (!in_array($column, ['table_id', 'customer_id'], true)) {
            throw new InvalidArgumentException('Unsupported reservation link column.');
        }

        $res = mysqli_query($conn, "
            SELECT $column AS linked_id,
                   COUNT(*) AS total,
                   SUM(status IN ('pending', 'confirmed') AND reservation_date >= CURDATE()) AS upcoming
            FROM reservations
            GROUP BY $column
        ");
        $counts = [];
        while ($row = mysqli_fetch_assoc($res)) {
            $counts[(int) $row['linked_id']] = ['total' => (int) $row['total'], 'upcoming' => (int) $row['upcoming']];
        }
        return $counts;
    }
}

if (!function_exists('get_reservation_delete_warning')) {
    /**
     * Confirmation text describing the reservations that would be deleted ('' when there are none).
     */
    function get_reservation_delete_warning(?array $counts): string
    {
        if (empty($counts['total'])) {
            return '';
        }
        return " WARNING: This will also permanently delete " . $counts['total'] . " linked reservation(s), including "
            . $counts['upcoming'] . " upcoming.";
    }
}

if (!function_exists('asset_version')) {
    /**
     * Last-modified time of a project asset, so browsers fetch a file again after it changes.
     */
    function asset_version(string $relative_path): int
    {
        return (int) @filemtime(dirname(__DIR__) . '/' . $relative_path);
    }
}
