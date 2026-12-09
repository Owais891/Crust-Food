<?php
/**
 * CRUST FOOD - Database Configuration
 * PDO connection to MySQL database.
 *
 * Change these values to match your XAMPP / server setup.
 */

// ===== EDIT THESE VALUES FOR YOUR ENVIRONMENT =====
define('DB_HOST', 'localhost');
define('DB_NAME', 'crust_food_db');
define('DB_USER', 'root');      // default XAMPP user
define('DB_PASS', '');          // default XAMPP password is empty
define('DB_CHARSET', 'utf8mb4');
// =================================================

/**
 * Get a shared PDO connection (singleton).
 *
 * @return PDO
 */
function db()
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            die('Database connection failed. Check the server error log and verify:<br>'
                . '1. XAMPP / MySQL is running.<br>'
                . '2. The database <b>crust_food_db</b> has been imported from <code>database/database.sql</code>.<br>'
                . '3. Credentials in <code>config/database.php</code> are correct.');
        }
    }
    return $pdo;
}
