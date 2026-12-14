<?php
/**
 * CRUST FOOD - Core Helper Functions
 * Requires config/database.php and config/app.php to be loaded first.
 */

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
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

/** Restrict post-authentication redirects to paths on this application origin. */
function safe_local_redirect_url($url, $fallback)
{
    if (!is_string($url)) {
        return $fallback;
    }

    $url = trim($url);
    if ($url === '' || preg_match('/[\r\n]/', $url)) {
        return $fallback;
    }

    $target = parse_url($url);
    $base = parse_url(BASE_URL);
    if ($target === false || $base === false || empty($target['path'])) {
        return $fallback;
    }

    $basePath = rtrim($base['path'] ?? '', '/');
    $requiredPrefix = $basePath === '' ? '/' : $basePath . '/';
    if ($target['path'][0] !== '/' || strpos($target['path'], $requiredPrefix) !== 0) {
        return $fallback;
    }

    if (isset($target['scheme']) || isset($target['host'])) {
        if (
            !isset($target['scheme'], $target['host'])
            || strtolower($target['scheme']) !== strtolower($base['scheme'] ?? '')
            || strtolower($target['host']) !== strtolower($base['host'] ?? '')
            || ($target['port'] ?? null) !== ($base['port'] ?? null)
            || isset($target['user'])
            || isset($target['pass'])
        ) {
            return $fallback;
        }
    }

    return $url;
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
function csrf_token_is_valid($expected, $provided)
{
    return is_string($expected)
        && $expected !== ''
        && is_string($provided)
        && $provided !== ''
        && hash_equals($expected, $provided);
}

function csrf_verify()
{
    if (!csrf_token_is_valid($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        http_response_code(403);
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

/** Build a WhatsApp URL from a Pakistan mobile number in local or international format. */
function whatsapp_url_from_phone($phone)
{
    $digits = preg_replace('/\D+/', '', (string)$phone);
    if (substr($digits, 0, 2) === '00') {
        $digits = substr($digits, 2);
    }
    if (substr($digits, 0, 1) === '0') {
        $digits = '92' . substr($digits, 1);
    } elseif (substr($digits, 0, 2) !== '92') {
        $digits = '92' . $digits;
    }

    return preg_match('/^92[0-9]{10}$/D', $digits)
        ? 'https://wa.me/' . $digits
        : null;
}

/** Currency formatter. */
function money($amount)
{
    $symbol = setting('currency_symbol', 'Rs ');
    return $symbol . number_format((float)$amount, 0, '.', ',');
}

/** Get the settlement status for a supplier purchase. */
function purchase_payment_status(float $total, float $paid): string
{
    if (round($total - $paid, 2) <= 0) {
        return 'paid';
    }

    return $paid > 0 ? 'partial' : 'unpaid';
}

/** Get the settlement status for an order after payments and refunds. */
function order_payment_status(float $total, float $netPaid): string
{
    $total = round($total, 2);
    $netPaid = round($netPaid, 2);
    if ($netPaid <= 0) {
        return $total > 0 ? 'refunded' : 'paid';
    }
    if ($netPaid >= $total) {
        return 'paid';
    }
    return 'failed';
}

/** Calculate and validate an order discount applied to the item subtotal. */
function calculate_order_discount($subtotal, $value, $type)
{
    if (!is_numeric($subtotal) || !is_numeric($value) || !in_array($type, ['fixed', 'percent'], true)) {
        throw new InvalidArgumentException('Enter a valid discount amount or percentage.');
    }

    $subtotal = round((float)$subtotal, 2);
    $value = (float)$value;
    if ($subtotal < 0 || $value < 0 || abs($value - round($value, 2)) > 0.000001) {
        throw new InvalidArgumentException('Discount must be a non-negative amount with at most two decimal places.');
    }

    if ($type === 'percent') {
        if ($value > 100) {
            throw new InvalidArgumentException('Percentage discount cannot exceed 100%.');
        }
        return round($subtotal * $value / 100, 2);
    }

    if ($value > $subtotal) {
        throw new InvalidArgumentException('A fixed discount cannot be greater than the order subtotal.');
    }

    return round($value, 2);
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

/** Get the bundled thumbnail filename for a known category name. */
function default_category_image_filename($categoryName)
{
    static $images = [
        'burgers' => 'burger-classic.jpg',
        'pizza' => 'pizza-cheese.jpg',
        'zinger' => 'burger-zinger.jpg',
        'fried chicken' => 'fried-chicken.jpg',
        'fries' => 'fries.jpg',
        'snacks' => 'chicken-nuggets.jpg',
        'drinks' => 'soft-drink.jpg',
        'deals and combos' => 'meal-combo.jpg',
    ];

    $name = trim((string)$categoryName);
    $key = function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name);
    return $images[$key] ?? '';
}

/** Get a bundled food thumbnail filename by food ID or category ID. */
function default_food_image_filename($foodId, $categoryId = 0)
{
    static $imagesByFood = [
        1 => 'burger-classic.jpg',
        2 => 'burger-chicken.jpg',
        3 => 'burger-double.jpg',
        4 => 'pizza-cheese.jpg',
        5 => 'pizza-pepperoni.jpg',
        6 => 'pizza-bbq.jpg',
        7 => 'burger-zinger.jpg',
        8 => 'meal-combo.jpg',
        9 => 'fried-chicken.jpg',
        10 => 'fried-chicken-wings.jpg',
        11 => 'fries.jpg',
        12 => 'loaded-fries.jpg',
        13 => 'chicken-nuggets.jpg',
        14 => 'soft-drink.jpg',
        15 => 'water-bottle.jpg',
        16 => 'meal-combo.jpg',
        17 => 'burger-double.jpg',
        18 => 'fried-chicken.jpg',
    ];
    static $imagesByCategory = [
        1 => 'burger-classic.jpg',
        2 => 'pizza-cheese.jpg',
        3 => 'burger-zinger.jpg',
        4 => 'fried-chicken.jpg',
        5 => 'fries.jpg',
        6 => 'chicken-nuggets.jpg',
        7 => 'soft-drink.jpg',
        8 => 'meal-combo.jpg',
    ];

    return $imagesByFood[(int)$foodId] ?? $imagesByCategory[(int)$categoryId] ?? '';
}

/** Resolve a food photo URL, preferring a valid uploaded image. */
function food_image_url(array $food)
{
    $image = basename((string)($food['image'] ?? $food['food_image'] ?? ''));
    if ($image !== '') {
        if (is_file(ROOT_PATH . '/uploads/food/' . $image)) {
            return UPLOADS_URL . '/food/' . $image;
        }
        if (is_file(ROOT_PATH . '/assets/images/food/' . $image)) {
            return ASSETS_URL . '/images/food/' . $image;
        }
    }

    $foodId = (int)($food['food_id'] ?? $food['id'] ?? 0);
    $categoryId = (int)($food['category_id'] ?? 0);
    $defaultImage = default_food_image_filename($foodId, $categoryId);
    return $defaultImage !== '' ? ASSETS_URL . '/images/food/' . $defaultImage : '';
}

/** Resolve a category photo URL, preferring a valid uploaded image. */
function category_image_url(array $category)
{
    $image = basename((string)($category['image'] ?? ''));
    if ($image !== '' && is_file(ROOT_PATH . '/uploads/categories/' . $image)) {
        return UPLOADS_URL . '/categories/' . $image;
    }

    $defaultImage = default_category_image_filename($category['name'] ?? '');
    return $defaultImage !== '' ? ASSETS_URL . '/images/food/' . $defaultImage : '';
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

function upload_mime_type_matches($extension, $tmpPath)
{
    if (!is_string($extension) || !is_string($tmpPath)) {
        return false;
    }

    $mimeTypes = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
    ];
    $extension = strtolower($extension);
    if (!isset($mimeTypes[$extension]) || !is_file($tmpPath) || !class_exists('finfo')) {
        return false;
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpPath);
    return is_string($mime) && in_array($mime, $mimeTypes[$extension], true);
}

function upload_file($field, $target_dir, $allowed = ['jpg','jpeg','png','gif','webp'])
{
    if (!isset($_FILES[$field])) {
        return null;
    }
    $file = $_FILES[$field];
    if (
        !is_array($file)
        || !isset($file['name'], $file['error'], $file['tmp_name'], $file['size'])
        || !is_string($file['name'])
        || !is_int($file['error'])
        || !is_string($file['tmp_name'])
        || !is_int($file['size'])
        || $file['size'] < 0
    ) {
        return ['error' => 'Invalid upload data.'];
    }
    if ($file['name'] === '' || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Upload failed (code ' . $file['error'] . ')'];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) {
        return ['error' => 'File type not allowed. Allowed: ' . implode(', ', $allowed)];
    }
    if ($file['size'] > 5 * 1024 * 1024) {
        return ['error' => 'File too large (max 5 MB).'];
    }
    if (!upload_mime_type_matches($ext, $file['tmp_name'])) {
        return ['error' => 'File contents do not match the selected file type.'];
    }
    $dir = ROOT_PATH . '/uploads/' . $target_dir;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $path = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $path)) {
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

/** Advance tables from occupied to cleaning to available on their timers. */
function sync_expired_dine_in_tables(PDO $pdo)
{
    $startCleaning = $pdo->prepare(
        "UPDATE tables t
         SET status = 'cleaning', updated_at = NOW()
         WHERE t.status = 'occupied'
           AND COALESCE(t.updated_at, t.created_at, NOW()) <= DATE_SUB(NOW(), INTERVAL 1 HOUR)
           AND NOT EXISTS (
               SELECT 1
               FROM orders active_order
               WHERE active_order.table_id = t.id
                 AND active_order.order_type = 'dine_in'
                 AND active_order.status NOT IN ('completed', 'delivered', 'cancelled')
           )"
    );
    $startCleaning->execute();
    $cleaningCount = $startCleaning->rowCount();

    $finishCleaning = $pdo->prepare(
        "UPDATE tables t
         SET status = 'available', updated_at = NOW()
         WHERE t.status = 'cleaning'
           AND t.updated_at <= DATE_SUB(NOW(), INTERVAL 20 MINUTE)
           AND NOT EXISTS (
               SELECT 1
               FROM orders active_order
               WHERE active_order.table_id = t.id
                 AND active_order.order_type = 'dine_in'
                 AND active_order.status NOT IN ('completed', 'delivered', 'cancelled')
           )"
    );
    $finishCleaning->execute();

    return [
        'cleaning' => $cleaningCount,
        'available' => $finishCleaning->rowCount(),
    ];
}

/** Count rows in a table with optional where. */
function count_rows($table, $where = '1=1', $params = [])
{
    $stmt = db()->prepare("SELECT COUNT(*) c FROM `$table` WHERE $where");
    $stmt->execute($params);
    $r = $stmt->fetch();
    return $r ? (int)$r['c'] : 0;
}
