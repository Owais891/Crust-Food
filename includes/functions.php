<?php
/**
 * CRUST FOOD - Core Helper Functions
 * Requires config/database.php and config/app.php to be loaded first.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ----------------------------------------------------------------
 |  Output / Security helpers
 +----------------------------------------------------------------*/

/** Escape output to prevent XSS. */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Redirect to a URL and stop execution. */
function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

/** Generate a CSRF token (stored in session). */
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Render a hidden CSRF input field. */
function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

/** Verify the CSRF token sent with a POST request. */
function csrf_verify()
{
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        die('CSRF token mismatch. Please go back and try again.');
    }
}

/** JSON response helper for API endpoints. */
function json_response($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ----------------------------------------------------------------
 |  Settings helper
 +----------------------------------------------------------------*/

/** Get a single setting value (cached). */
function setting($key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        try {
            $stmt = db()->query('SELECT key_name, value FROM settings');
            foreach ($stmt->fetchAll() as $row) {
                $cache[$row['key_name']] = $row['value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return $cache[$key] ?? $default;
}

/** Update a setting. */
function set_setting($key, $value)
{
    $stmt = db()->prepare('INSERT INTO settings (key_name, value) VALUES (?, ?)
                           ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $stmt->execute([$key, $value]);
}

/** Currency formatter. */
function money($amount)
{
    $symbol = setting('currency_symbol', 'Rs ');
    return $symbol . number_format((float)$amount, 0, '.', ',');
}

/** Parse a cart key into its food and optional size IDs. */
function parse_cart_key($key)
{
    if (!preg_match('/^([1-9]\d*)(?::([1-9]\d*))?$/', (string)$key, $matches)) {
        return [0, 0];
    }
    return [(int)$matches[1], isset($matches[2]) ? (int)$matches[2] : 0];
}

/** Load the active size and price options for one food item. */
function food_size_options(PDO $pdo, $foodId)
{
    $stmt = $pdo->prepare('SELECT id, size_name, price FROM food_item_sizes
                           WHERE food_id = ? AND is_available = 1
                           ORDER BY sort_order, id');
    $stmt->execute([(int)$foodId]);
    return $stmt->fetchAll();
}

/** Identify bundled food photography that is shared across multiple menu items. */
function is_bundled_food_image($filename)
{
    $filename = (string)$filename;
    return strpos($filename, 'menu-') === 0 || in_array($filename, [
        'burger.jpg',
        'chicken.jpg',
        'fries.jpg',
        'pasta.jpg',
        'pizza.jpg',
        'shawarma.jpg',
    ], true);
}

/** Parse admin-entered size lines in "Name: price" format. */
function parse_food_sizes($value, &$error = null)
{
    $sizes = [];
    $seen = [];
    foreach (preg_split('/\r\n|\r|\n/', trim((string)$value)) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (!preg_match('/^([^:]{1,40}):\s*(\d+(?:\.\d{1,2})?)$/D', $line, $matches)) {
            $error = 'Sizes must use one "Name: price" entry per line.';
            return [];
        }
        $name = trim($matches[1]);
        $key = function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name);
        if ($name === '' || isset($seen[$key]) || count($sizes) >= 20) {
            $error = 'Size names must be unique, and no more than 20 sizes may be added.';
            return [];
        }
        $seen[$key] = true;
        $sizes[] = ['name' => $name, 'price' => (float)$matches[2]];
    }
    return $sizes;
}

/** Replace all size options for a food item after its product row is saved. */
function save_food_sizes(PDO $pdo, $foodId, array $sizes)
{
    $pdo->prepare('DELETE FROM food_item_sizes WHERE food_id = ?')->execute([(int)$foodId]);
    $stmt = $pdo->prepare('INSERT INTO food_item_sizes (food_id, size_name, price, sort_order)
                           VALUES (?, ?, ?, ?)');
    foreach ($sizes as $index => $size) {
        $stmt->execute([(int)$foodId, $size['name'], $size['price'], $index]);
    }
}

/** Format a date for display. */
function fmt_date($datetime, $format = 'd M, Y')
{
    if (empty($datetime)) return '-';
    return date($format, strtotime($datetime));
}

/** Format a datetime for display. */
function fmt_datetime($datetime)
{
    if (empty($datetime)) return '-';
    return date('d M, Y h:i A', strtotime($datetime));
}

/* ----------------------------------------------------------------
 |  Auth helpers
 +----------------------------------------------------------------*/

function is_logged_in()
{
    return !empty($_SESSION['user_id']);
}

function is_customer_logged_in()
{
    return !empty($_SESSION['customer_id']);
}

function current_user()
{
    if (!is_logged_in()) return null;
    static $user = null;
    if ($user === null) {
        $stmt = db()->prepare('SELECT u.*, r.name AS role_name
                               FROM users u
                               JOIN roles r ON r.id = u.role_id
                               WHERE u.id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
    }
    return $user;
}

function current_customer()
{
    if (!is_customer_logged_in()) return null;
    static $c = null;
    if ($c === null) {
        $stmt = db()->prepare('SELECT * FROM customers WHERE id = ?');
        $stmt->execute([$_SESSION['customer_id']]);
        $c = $stmt->fetch() ?: null;
    }
    return $c;
}

function current_role()
{
    $u = current_user();
    return $u ? $u['role_name'] : null;
}

/** Check if the current user has a specific permission. */
function can($permission)
{
    $u = current_user();
    if (!$u) return false;
    if (in_array($u['role_name'], ['super_admin', 'restaurant_admin'])) return true;
    $stmt = db()->prepare('SELECT 1 FROM role_permissions rp
                           JOIN permissions p ON p.id = rp.permission_id
                           WHERE rp.role_id = ? AND p.name = ?');
    $stmt->execute([$u['role_id'], $permission]);
    return (bool)$stmt->fetch();
}

/** Require a permission or deny access. */
function require_permission($permission)
{
    if (!can($permission)) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;text-align:center;padding:60px;">
              <h2>403 - Access Denied</h2>
              <p>You do not have permission to access this page.</p>
              <a href="' . BASE_URL . '/admin/dashboard/">Back to Dashboard</a>
            </div>');
    }
}

/* ----------------------------------------------------------------
 |  Logging & flash messages
 +----------------------------------------------------------------*/

function log_activity($action, $module, $description = '')
{
    try {
        $stmt = db()->prepare('INSERT INTO activity_logs
                               (user_id, user_type, action, module, description, ip_address)
                               VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            isset($_SESSION['user_id']) ? 'user' : 'customer',
            $action, $module, $description,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    } catch (Throwable $e) { /* ignore logging failures */ }
}

function set_flash($type, $message)
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flash()
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/* ----------------------------------------------------------------
 |  Uploads
 +----------------------------------------------------------------*/

function upload_file($field, $target_dir, $allowed = ['jpg','jpeg','png','gif','webp'])
{
    if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Upload failed (code ' . $_FILES[$field]['error'] . ')'];
    }
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) {
        return ['error' => 'File type not allowed. Allowed: ' . implode(', ', $allowed)];
    }
    if ($_FILES[$field]['size'] > 5 * 1024 * 1024) {
        return ['error' => 'File too large (max 5 MB).'];
    }
    $dir = ROOT_PATH . '/uploads/' . $target_dir;
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $path = $dir . '/' . $name;
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $path)) {
        return ['error' => 'Could not save uploaded file.'];
    }
    return ['file' => $name, 'url' => UPLOADS_URL . '/' . $target_dir . '/' . $name];
}

/* ----------------------------------------------------------------
 |  Misc
 +----------------------------------------------------------------*/

/** Generate a unique order number like ORD-20241202-AB12 */
function generate_order_number()
{
    return 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
}

function generate_payment_number()
{
    return 'PAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
}

function generate_purchase_number()
{
    return 'PUR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
}

/** Get a single row by id. */
function find($table, $id)
{
    $stmt = db()->prepare("SELECT * FROM `$table` WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Count rows in a table with optional where. */
function count_rows($table, $where = '1=1', $params = [])
{
    $stmt = db()->prepare("SELECT COUNT(*) c FROM `$table` WHERE $where");
    $stmt->execute($params);
    $r = $stmt->fetch();
    return $r ? (int)$r['c'] : 0;
}
