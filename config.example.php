<?php
/**
 * AutoCare Car Maintenance Management System
 * Global Configuration & Security Helper File
 * PHP 8+ / PDO / MySQL
 */

// 1. Session Configuration (Secure Session Settings)
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

// 2. Database Connection Constants
// Ø¹Ø¯ÙÙ ÙØ°Ù Ø§ÙØ¨ÙØ§ÙØ§Øª Ø­Ø³Ø¨ Ø§Ø³ØªØ¶Ø§ÙØªÙ (XAMPP Ø£Ù InfinityFree)
define('DB_HOST', 'localhost);
define('DB_NAME', '');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// 3. Dynamic Base URL Detection
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$baseUrl = rtrim($protocol . $host . ($scriptDir === '/' ? '' : $scriptDir), '/');
define('BASE_URL', $baseUrl);

// 4. PDO Database Singleton Connection
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die("Ø®Ø·Ø£ ÙÙ Ø§ÙØ§ØªØµØ§Ù Ø¨ÙØ§Ø¹Ø¯Ø© Ø§ÙØ¨ÙØ§ÙØ§Øª: ÙØ±Ø¬Ù Ø§ÙØªØ­ÙÙ ÙÙ ÙÙÙ config.php ÙØªØ£ÙÙØ¯ Ø§Ø³ØªÙØ±Ø§Ø¯ database.sql.");
        }
    }
    return $pdo;
}

// 5. Check if System Has Admin Created
function has_admin(): bool {
    try {
        $stmt = db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
        return (int)$stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        return false;
    }
}

// 6. Security: CSRF Protection
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            die("Ø·ÙØ¨ ØºÙØ± ÙØµØ±Ø­ Ø¨Ù (ÙØ´Ù Ø§ÙØªØ­ÙÙ ÙÙ Ø±ÙØ² Ø§ÙØ­ÙØ§ÙØ© CSRF). ÙØ±Ø¬Ù Ø§ÙØ¹ÙØ¯Ø© ÙØ¥Ø¹Ø§Ø¯Ø© Ø§ÙÙØ­Ø§ÙÙØ©.");
        }
    }
}

// 7. Security: Sanitization & Escaping
function clean(mixed $data): string {
    if (is_array($data)) {
        return '';
    }
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

// 8. Flash Messages (Success & Errors)
function set_flash(string $type, string $message): void {
    $_SESSION['flash'] = [
        'type' => $type, // 'success', 'danger', 'warning', 'info'
        'message' => $message
    ];
}

function get_flash(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// 9. Authentication & Authorization Helpers
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

function current_user(): ?array {
    if (!is_logged_in()) {
        return null;
    }
    return [
        'id'       => (int)$_SESSION['user_id'],
        'name'     => $_SESSION['user_name'] ?? '',
        'username' => $_SESSION['user_username'] ?? '',
        'email'    => $_SESSION['user_email'] ?? '',
        'role'     => $_SESSION['user_role'] ?? '',
    ];
}

function force_logout(string $message = ''): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
    }
    session_destroy();
    if ($message !== '') {
        session_start();
        set_flash('danger', $message);
    }
    header('Location: login.php');
    exit;
}

function is_primary_admin(int $userId): bool {
    try {
        $stmt = db()->prepare("SELECT is_primary_admin FROM users WHERE id = :id AND role = 'admin' LIMIT 1");
        $stmt->execute([':id' => $userId]);
        return (int)$stmt->fetchColumn() === 1;
    } catch (Exception $e) {
        try {
            $stmt = db()->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1");
            return (int)$stmt->fetchColumn() === $userId;
        } catch (Exception $e2) {
            return false;
        }
    }
}

function current_is_primary_admin(): bool {
    $user = current_user();
    return $user ? is_primary_admin($user['id']) : false;
}

function require_primary_admin(): void {
    if (!is_logged_in()) {
        set_flash('danger', 'ÙØ±Ø¬Ù ØªØ³Ø¬ÙÙ Ø§ÙØ¯Ø®ÙÙ Ø£ÙÙØ§Ù.');
        header('Location: login.php');
        exit;
    }
    if (($_SESSION['user_role'] ?? '') !== 'admin' || !current_is_primary_admin()) {
        http_response_code(403);
        die("ØºÙØ± ÙØµØ±Ø­ ÙÙ Ø¨Ø§ÙÙØµÙÙ Ø¥ÙÙ Ø¥Ø¯Ø§Ø±Ø© Ø§ÙÙØ¯Ø±Ø§Ø¡.");
    }
}

function require_auth(array $allowed_roles = []): void {
    if (!is_logged_in()) {
        set_flash('danger', 'ÙØ±Ø¬Ù ØªØ³Ø¬ÙÙ Ø§ÙØ¯Ø®ÙÙ Ø£ÙÙØ§Ù ÙÙÙØµÙÙ Ø¥ÙÙ ÙØ°Ù Ø§ÙØµÙØ­Ø©.');
        header("Location: login.php");
        exit;
    }

    // Automatic inactivity timeout: 5 minutes.
    ensure_user_account_schema();
    ensure_extended_schema();
    $timeoutSeconds = 300;
    $lastActivity = (int)($_SESSION['last_activity'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) >= $timeoutSeconds) {
        force_logout('Ø§ÙØªÙØª Ø§ÙØ¬ÙØ³Ø© Ø¨Ø³Ø¨Ø¨ Ø¹Ø¯Ù Ø§Ø³ØªØ®Ø¯Ø§Ù Ø§ÙÙØ¸Ø§Ù ÙÙØ¯Ø© 5 Ø¯ÙØ§Ø¦Ù. ÙØ±Ø¬Ù ØªØ³Ø¬ÙÙ Ø§ÙØ¯Ø®ÙÙ ÙÙ Ø¬Ø¯ÙØ¯.');
    }
    $_SESSION['last_activity'] = time();

    try {
        $stmt = db()->prepare("SELECT id, name, username, email, role, status FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$_SESSION['user_id']]);
        $dbUser = $stmt->fetch();

        if (!$dbUser || $dbUser['status'] !== 'active') {
            force_logout($dbUser ? 'ØªÙ Ø¥ÙÙØ§Ù Ø­Ø³Ø§Ø¨Ù Ø£Ù ÙÙ ØªØªÙ Ø§ÙÙÙØ§ÙÙØ© Ø¹ÙÙÙ Ø¨Ø¹Ø¯.' : 'ØªÙ Ø­Ø°Ù Ø­Ø³Ø§Ø¨Ù ÙÙ Ø§ÙÙØ¸Ø§Ù.');
        }

        if (($dbUser['role'] ?? '') !== ($_SESSION['user_role'] ?? '')) {
            force_logout('ØªÙ ØªØºÙÙØ± ØµÙØ§Ø­ÙØ§Øª Ø­Ø³Ø§Ø¨Ù. ÙØ±Ø¬Ù ØªØ³Ø¬ÙÙ Ø§ÙØ¯Ø®ÙÙ ÙÙ Ø¬Ø¯ÙØ¯.');
        }

        $_SESSION['user_name'] = $dbUser['name'];
        $_SESSION['user_username'] = $dbUser['username'];
        $_SESSION['user_email'] = $dbUser['email'];
    } catch (Exception $e) {
        force_logout('ØªØ¹Ø°Ø± Ø§ÙØªØ­ÙÙ ÙÙ Ø­Ø³Ø§Ø¨Ù. ÙØ±Ø¬Ù ØªØ³Ø¬ÙÙ Ø§ÙØ¯Ø®ÙÙ ÙÙ Ø¬Ø¯ÙØ¯.');
    }

    $userRole = $_SESSION['user_role'] ?? '';
    if (!empty($allowed_roles) && !in_array($userRole, $allowed_roles, true)) {
        http_response_code(403);
        die("ØºÙØ± ÙØµØ±Ø­ ÙÙ Ø¨Ø§ÙÙØµÙÙ Ø¥ÙÙ ÙØ°Ù Ø§ÙØµÙØ­Ø©.");
    }
}

// 10. System Permissions Definitions & Management
const SYSTEM_PERMISSIONS = [
    'manage_users' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø§ÙÙØ³ØªØ®Ø¯ÙÙÙ',
        'category'      => 'Ø§ÙÙØ³ØªØ®Ø¯ÙÙÙ ÙØ§ÙØ£ÙØ§Ù',
        'description'   => 'Ø¥Ø¯Ø§Ø±Ø© Ø­Ø³Ø§Ø¨Ø§Øª Ø§ÙÙØ³ØªØ®Ø¯ÙÙÙ ÙÙÙ Ø§ÙØµÙØ§Ø­ÙØ§Øª Ø§ÙÙÙÙÙØ­Ø© ÙÙØ°Ø§ Ø§ÙÙØ¯ÙØ±',
        'default_roles' => ['admin']
    ],
    'manage_employees' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø§ÙÙÙØ¸ÙÙÙ',
        'category'      => 'Ø§ÙÙØ³ØªØ®Ø¯ÙÙÙ ÙØ§ÙØ£ÙØ§Ù',
        'description'   => 'Ø¥Ø¶Ø§ÙØ© ÙØªØ¹Ø¯ÙÙ ÙØ­Ø°Ù ÙØªØ¹Ø·ÙÙ ÙØªÙØ¹ÙÙ Ø­Ø³Ø§Ø¨Ø§Øª Ø§ÙÙÙØ¸ÙÙÙ',
        'default_roles' => ['admin']
    ],
    'manage_admins' => [
         'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø§ÙÙØ¯Ø±Ø§Ø¡',
         'category'      => 'Ø§ÙÙØ³ØªØ®Ø¯ÙÙÙ ÙØ§ÙØ£ÙØ§Ù',
         'description'   => 'Ø¥Ø¶Ø§ÙØ© ÙØªØ¹Ø¯ÙÙ ÙØªÙØ¹ÙÙ ÙØ­Ø°Ù ÙØ§Ø³ØªØ¹Ø±Ø§Ø¶ Ø­Ø³Ø§Ø¨Ø§Øª Ø§ÙÙØ¯Ø±Ø§Ø¡ Ø§ÙØ¢Ø®Ø±ÙÙ',
         'default_roles' => ['admin']
     ],
    'manage_customers' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø§ÙØ¹ÙÙØ§Ø¡',
        'category'      => 'Ø§ÙØ¹ÙÙØ§Ø¡ ÙØ§ÙØ³ÙØ§Ø±Ø§Øª',
        'description'   => 'Ø¥Ø¶Ø§ÙØ© ÙØªØ¹Ø¯ÙÙ ÙØ­Ø°Ù ÙØªØµÙØ­ Ø³Ø¬ÙØ§Øª Ø§ÙØ¹ÙÙØ§Ø¡ Ø¨Ø§ÙÙØ±ÙØ²',
        'default_roles' => ['admin', 'employee']
    ],
    'manage_vehicles' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø³ÙØ§Ø±Ø§Øª Ø§ÙØ¹ÙÙØ§Ø¡',
        'category'      => 'Ø§ÙØ¹ÙÙØ§Ø¡ ÙØ§ÙØ³ÙØ§Ø±Ø§Øª',
        'description'   => 'ØªØ³Ø¬ÙÙ ÙØªØ¹Ø¯ÙÙ ÙØ­Ø°Ù Ø³ÙØ§Ø±Ø§Øª Ø§ÙØ¹ÙÙØ§Ø¡ ÙØ¨ÙØ§ÙØ§ØªÙØ§',
        'default_roles' => ['admin', 'employee', 'customer']
    ],
    'manage_services' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø§ÙØ®Ø¯ÙØ§Øª ÙØ§ÙØ£Ø³Ø¹Ø§Ø±',
        'category'      => 'Ø®Ø¯ÙØ§Øª Ø§ÙØµÙØ§ÙØ©',
        'description'   => 'Ø¥Ø¶Ø§ÙØ© ÙØªØ¹Ø¯ÙÙ ÙØ­Ø°Ù ÙØªÙØ¹ÙÙ Ø£Ø³Ø¹Ø§Ø± ÙÙØ§Ø¦ÙØ© Ø§ÙØ®Ø¯ÙØ§Øª',
        'default_roles' => ['admin', 'employee']
    ],
    'manage_work_orders' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ© Ø§ÙØ´Ø§ÙÙØ©',
        'category'      => 'Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ©',
        'description'   => 'Ø¥Ø¯Ø§Ø±Ø© ÙÙØªØ§Ø¨Ø¹Ø© ÙØªØ­Ø¯ÙØ« Ø¬ÙÙØ¹ Ø¨Ø·Ø§ÙØ§Øª ÙØ£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ© ÙØªØ¹ÙÙÙ Ø§ÙÙÙÙÙÙ',
        'default_roles' => ['admin', 'employee']
    ],
    'create_work_orders' => [
        'name'          => 'Ø¥ÙØ´Ø§Ø¡ Ø·ÙØ¨/Ø£ÙØ± ØµÙØ§ÙØ©',
        'category'      => 'Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ©',
        'description'   => 'ÙØªØ­ ÙØ§Ø±Øª Ø£Ù Ø·ÙØ¨ ØµÙØ§ÙØ© Ø¬Ø¯ÙØ¯ ÙÙÙØ±ÙØ¨Ø© ÙØªØ­Ø¯ÙØ¯ Ø§ÙØ¹Ø·Ù',
        'default_roles' => ['admin', 'employee', 'customer']
    ],
    'view_work_orders' => [
        'name'          => 'Ø¹Ø±Ø¶ Ø·ÙØ¨Ø§Øª Ø§ÙØµÙØ§ÙØ©',
        'category'      => 'Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ©',
        'description'   => 'ØªØµÙØ­ ÙØ§Ø³ØªØ¹Ø±Ø§Ø¶ ÙØ§Ø¦ÙØ© Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ© ÙØªÙØ§ØµÙÙÙØ§',
        'default_roles' => ['admin', 'employee', 'customer']
    ],
    'edit_work_orders' => [
        'name'          => 'ØªØ¹Ø¯ÙÙ Ø·ÙØ¨Ø§Øª Ø§ÙØµÙØ§ÙØ©',
        'category'      => 'Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ©',
        'description'   => 'ØªØ¹Ø¯ÙÙ Ø¨ÙØ§ÙØ§Øª ÙÙØ­Øµ ÙØªØ´Ø®ÙØµ ÙØ±ÙØª Ø§ÙØµÙØ§ÙØ© ÙØ§ÙØªÙØ§ÙÙÙ',
        'default_roles' => ['admin', 'employee']
    ],
    'delete_work_orders' => [
        'name'          => 'Ø­Ø°Ù Ø·ÙØ¨Ø§Øª Ø§ÙØµÙØ§ÙØ©',
        'category'      => 'Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ©',
        'description'   => 'Ø­Ø°Ù ÙØ¥ÙØºØ§Ø¡ ÙØ±ÙØª Ø§ÙØµÙØ§ÙØ© ÙÙ Ø§ÙÙØ¸Ø§Ù',
        'default_roles' => ['admin']
    ],
    'delete_records' => [
        'name'          => 'Ø­Ø°Ù Ø§ÙØ³Ø¬ÙØ§Øª ÙØ§ÙØ¨ÙØ§ÙØ§Øª',
        'category'      => 'Ø§ÙØ£ÙØ§Ù ÙØ§ÙØ­Ø°Ù',
        'description'   => 'Ø­Ø°Ù Ø³Ø¬ÙØ§Øª Ø§ÙØ¹ÙÙØ§Ø¡ ÙØ§ÙØ³ÙØ§Ø±Ø§Øª ÙØ®Ø¯ÙØ§Øª Ø§ÙØµÙØ§ÙØ© Ø¨Ø´ÙÙ ÙÙØ§Ø¦Ù ÙÙ Ø§ÙÙØ¸Ø§Ù',
        'default_roles' => ['admin']
    ],
    'update_work_order_status' => [
        'name'          => 'ØªØ­Ø¯ÙØ« Ø­Ø§ÙØ© Ø§ÙØµÙØ§ÙØ©',
        'category'      => 'Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ©',
        'description'   => 'ØªØºÙÙØ± ÙØ±Ø­ÙØ© Ø§ÙØ¹ÙÙ (ÙØ­ØµØ ØµÙØ§ÙØ©Ø Ø§ÙØªÙØ§ÙØ ØªØ³ÙÙÙ)',
        'default_roles' => ['admin', 'employee']
    ],
    'manage_invoices' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø§ÙÙÙØ§ØªÙØ± ÙØ§ÙÙØ¯ÙÙØ¹Ø§Øª',
        'category'      => 'Ø§ÙÙØ§ÙÙØ© ÙØ§ÙÙÙØ§ØªÙØ±',
        'description'   => 'Ø¥ØµØ¯Ø§Ø± Ø§ÙÙÙØ§ØªÙØ±Ø ØªØ³Ø¬ÙÙ Ø§ÙÙØ¯ÙÙØ¹Ø§ØªØ ÙØ·Ø¨Ø§Ø¹Ø© Ø³ÙØ¯Ø§Øª Ø§ÙÙØ¨Ø¶',
        'default_roles' => ['admin', 'employee']
    ],
    'give_discount' => [
        'name'          => 'ØµÙØ§Ø­ÙØ© Ø¥Ø¹Ø·Ø§Ø¡ Ø§ÙØ®ØµÙ ÙÙÙÙØ¸Ù',
        'category'      => 'Ø§ÙÙØ§ÙÙØ© ÙØ§ÙÙÙØ§ØªÙØ±',
        'description'   => 'ØµÙØ§Ø­ÙØ© ØªÙÙÙÙ Ø§ÙÙÙØ¸Ù ÙÙ Ø¥Ø¹Ø·Ø§Ø¡ ÙØªØ·Ø¨ÙÙ Ø§ÙØ®ØµÙ Ø§ÙÙØ§ÙÙ ÙÙØ¹ÙÙÙ Ø¹ÙØ¯ Ø¥ÙØ´Ø§Ø¡ Ø§ÙÙØ§ØªÙØ±Ø© Ø£Ù Ø§ÙØ¯ÙØ¹',
        'default_roles' => ['admin'] // Admin only by default; granted explicitly by admin in permissions matrix
    ],
    'view_reports' => [
        'name'          => 'Ø¹Ø±Ø¶ Ø§ÙØªÙØ§Ø±ÙØ± ÙØ³Ø¬ÙØ§Øª Ø§ÙØ¹ÙÙÙØ§Øª',
        'category'      => 'Ø§ÙØªÙØ§Ø±ÙØ± ÙØ§ÙØ±ÙØ§Ø¨Ø©',
        'description'   => 'Ø§ÙØ§Ø·ÙØ§Ø¹ Ø¹ÙÙ Ø§ÙØ¥ÙØ±Ø§Ø¯Ø§Øª ÙØ§ÙØ£Ø±Ø¨Ø§Ø­ ÙØ³Ø¬Ù ØªØ¯ÙÙÙ Ø§ÙØ¹ÙÙÙØ§Øª',
        'default_roles' => ['admin']
    ],
    'request_account_statement' => [
        'name'          => 'Ø·ÙØ¨ ÙØ´Ù Ø§ÙØ­Ø³Ø§Ø¨ Ø§ÙÙØ§ÙÙ',
        'category'      => 'Ø§ÙÙØ§ÙÙØ© ÙØ§ÙÙÙØ§ØªÙØ±',
        'description'   => 'Ø·ÙØ¨ ÙØªØµØ¯ÙØ± ÙØ´Ù Ø­Ø³Ø§Ø¨ Ø§ÙÙØ¹Ø§ÙÙØ§Øª ÙØ§ÙÙØ¯ÙÙØ¹Ø§Øª',
        'default_roles' => ['admin', 'customer']
    ],
    'view_own_data' => [
        'name'          => 'Ø¹Ø±Ø¶ Ø§ÙØ¨ÙØ§ÙØ§Øª Ø§ÙØ®Ø§ØµØ©',
        'category'      => 'Ø§ÙØ­Ø³Ø§Ø¨ Ø§ÙØ´Ø®ØµÙ',
        'description'   => 'Ø¹Ø±Ø¶ Ø§ÙØ­Ø³Ø§Ø¨ Ø§ÙØ´Ø®ØµÙ ÙØ³ÙØ§Ø±Ø§Øª ÙÙÙØ§ØªÙØ± Ø§ÙÙØ³ØªØ®Ø¯Ù Ø§ÙØ®Ø§ØµØ©',
        'default_roles' => ['admin', 'employee', 'customer']
    ],
    'manage_password_reset_requests' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø·ÙØ¨Ø§Øª Ø§Ø³ØªØ¹Ø§Ø¯Ø© ÙÙÙØ© Ø§ÙÙØ±ÙØ±',
        'category'      => 'Ø§ÙÙØ³ØªØ®Ø¯ÙÙÙ ÙØ§ÙØ£ÙØ§Ù',
        'description'   => 'Ø§Ø³ØªØ¹Ø±Ø§Ø¶ ÙØ§Ø¹ØªÙØ§Ø¯ Ø·ÙØ¨Ø§Øª Ø§Ø³ØªØ¹Ø§Ø¯Ø© ÙÙÙØ© Ø§ÙÙØ±ÙØ± ÙÙÙØ³ØªØ®Ø¯ÙÙÙ',
        'default_roles' => []
    ],
    'manage_inventory' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© ÙØ·Ø¹ Ø§ÙØºÙØ§Ø± ÙØ§ÙÙØ®Ø²ÙÙ',
        'category'      => 'Ø§ÙÙØ®Ø²ÙÙ',
        'description'   => 'Ø¥Ø¶Ø§ÙØ© ÙØªØ¹Ø¯ÙÙ ÙØ­Ø°Ù ÙØ·Ø¹ Ø§ÙØºÙØ§Ø± ÙÙØªØ§Ø¨Ø¹Ø© Ø§ÙÙÙÙØ§Øª ÙØ§ÙØ£Ø³Ø¹Ø§Ø±',
        'default_roles' => ['admin', 'employee']
    ],
    'manage_appointments' => [
        'name'          => 'Ø¥Ø¯Ø§Ø±Ø© Ø§ÙÙÙØ§Ø¹ÙØ¯',
        'category'      => 'Ø§ÙÙÙØ§Ø¹ÙØ¯',
        'description'   => 'Ø¥ÙØ´Ø§Ø¡ ÙØªØ¹Ø¯ÙÙ ÙØ¥ÙØºØ§Ø¡ ÙÙØªØ§Ø¨Ø¹Ø© ÙÙØ§Ø¹ÙØ¯ Ø§ÙØµÙØ§ÙØ©',
        'default_roles' => ['admin', 'employee', 'customer']
    ],
    'view_vehicle_history' => [
        'name'          => 'Ø¹Ø±Ø¶ Ø³Ø¬Ù ØµÙØ§ÙØ© Ø§ÙØ³ÙØ§Ø±Ø©',
        'category'      => 'Ø£ÙØ§ÙØ± Ø§ÙØµÙØ§ÙØ©',
        'description'   => 'Ø¹Ø±Ø¶ Ø§ÙØªØ§Ø±ÙØ® Ø§ÙÙØ§ÙÙ ÙØ£ÙØ§ÙØ± ØµÙØ§ÙØ© Ø§ÙØ³ÙØ§Ø±Ø© ÙÙÙØ§ØªÙØ±ÙØ§',
        'default_roles' => ['admin', 'employee', 'customer']
    ],
    'manage_backups' => [
        'name'          => 'Ø§ÙÙØ³Ø® Ø§ÙØ§Ø­ØªÙØ§Ø·Ù ÙÙØ§Ø¹Ø¯Ø© Ø§ÙØ¨ÙØ§ÙØ§Øª',
        'category'      => 'Ø§ÙØ£ÙØ§Ù ÙØ§ÙØ±ÙØ§Ø¨Ø©',
        'description'   => 'Ø¥ÙØ´Ø§Ø¡ ÙØ³Ø®Ø© SQL Ø§Ø­ØªÙØ§Ø·ÙØ© ÙÙ Ø¨ÙØ§ÙØ§Øª Ø§ÙÙØ¸Ø§Ù',
        'default_roles' => ['admin']
    ]
];

// Ensure user_permissions table exists in DB automatically
function ensure_permissions_table(): void {
    static $checked = false;
    if ($checked) return;
    try {
        db()->exec("
            CREATE TABLE IF NOT EXISTS `user_permissions` (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `user_id` INT UNSIGNED NOT NULL,
              `permission_key` VARCHAR(50) NOT NULL,
              `is_granted` TINYINT(1) NOT NULL DEFAULT 1,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              UNIQUE KEY `uk_user_permission` (`user_id`, `permission_key`),
              CONSTRAINT `fk_perm_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $checked = true;
    } catch (Exception $e) {
        // Table may already exist or DB restricted
    }
}

// Check permission for a specific user ID
function user_has_permission(int $userId, string $permissionKey, ?string $userRole = null): bool {
    if (!isset(SYSTEM_PERMISSIONS[$permissionKey])) {
        return false;
    }

    $pdo = db();
    if ($userRole === null) {
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $userId]);
        $userRole = $stmt->fetchColumn() ?: '';
    }

    // The primary admin has all permissions. Additional admins cannot manage
    // admins or the permission matrix, but their other operational permissions
    // are controlled by the primary admin through user_permissions.
    if ($userRole === 'admin') {
        if (is_primary_admin($userId)) {
            return true;
        }

        // These two capabilities are permanently reserved for the primary admin.
        if (in_array($permissionKey, ['manage_admins', 'manage_backups'], true)) {
            return false;
        }
    }

    ensure_permissions_table();

    try {
        // Check for custom override in user_permissions table
        $stmt = $pdo->prepare("SELECT is_granted FROM user_permissions WHERE user_id = :uid AND permission_key = :pkey LIMIT 1");
        $stmt->execute([':uid' => $userId, ':pkey' => $permissionKey]);
        $row = $stmt->fetch();

        if ($row !== false) {
            return (bool)$row['is_granted'];
        }
    } catch (PDOException $e) {
        // Fallback to default role check
    }

    // Default fallback based on role
    $defaultRoles = SYSTEM_PERMISSIONS[$permissionKey]['default_roles'] ?? [];
    return in_array($userRole, $defaultRoles, true);
}

// Check permission for current logged-in user
function has_permission(string $permissionKey): bool {
    $user = current_user();
    if (!$user) {
        return false;
    }
    return user_has_permission($user['id'], $permissionKey, $user['role']);
}

// Enforce permission backend protection
function require_permission(string $permissionKey): void {
    if (!is_logged_in()) {
        set_flash('danger', 'ÙØ±Ø¬Ù ØªØ³Ø¬ÙÙ Ø§ÙØ¯Ø®ÙÙ Ø£ÙÙØ§Ù ÙÙÙØµÙÙ Ø¥ÙÙ ÙØ°Ù Ø§ÙØµÙØ­Ø©.');
        header("Location: login.php");
        exit;
    }

    if (!has_permission($permissionKey)) {
        http_response_code(403);
        die("
            <div style='font-family: sans-serif; direction: rtl; text-align: center; padding: 50px 20px; background: #0f172a; color: #f8fafc; min-height: 100vh;'>
                <div style='max-width: 500px; margin: 0 auto; background: #1e293b; padding: 30px; border-radius: 12px; border: 1px solid #334155; box-shadow: 0 10px 25px rgba(0,0,0,0.5);'>
                    <div style='font-size: 50px; margin-bottom: 15px;'>ð«</div>
                    <h2 style='color: #ef4444; margin-bottom: 10px;'>ØºÙØ± ÙØµØ±Ø­ ÙÙ Ø¨Ø§ÙÙØµÙÙ!</h2>
                    <p style='color: #94a3b8; margin-bottom: 25px;'>ÙÙØ³ ÙØ¯ÙÙ Ø§ÙØµÙØ§Ø­ÙØ© Ø§ÙÙØ§ÙÙØ© (" . htmlspecialchars(SYSTEM_PERMISSIONS[$permissionKey]['name'] ?? $permissionKey) . ") ÙØ¥Ø¬Ø±Ø§Ø¡ ÙØ°Ù Ø§ÙØ¹ÙÙÙØ© Ø£Ù ØªØµÙØ­ ÙØ°Ù Ø§ÙØµÙØ­Ø©.</p>
                    <a href='dashboard.php' style='display: inline-block; background: #3b82f6; color: #fff; padding: 10px 24px; border-radius: 8px; text-decoration: none; font-weight: bold;'>Ø§ÙØ¹ÙØ¯Ø© ÙÙÙØ­Ø© Ø§ÙÙØ¤Ø´Ø±Ø§Øª</a>
                </div>
            </div>
        ");
    }
}

// Fetch all permissions status for a specific user
function get_user_permissions_map(int $userId, string $userRole): array {
    ensure_permissions_table();
    $result = [];
    $pdo = db();

    $customOverrides = [];
    try {
        $stmt = $pdo->prepare("SELECT permission_key, is_granted FROM user_permissions WHERE user_id = :uid");
        $stmt->execute([':uid' => $userId]);
        while ($row = $stmt->fetch()) {
            $customOverrides[$row['permission_key']] = (bool)$row['is_granted'];
        }
    } catch (Exception $e) {}

    foreach (SYSTEM_PERMISSIONS as $key => $perm) {
        $isDefault = in_array($userRole, $perm['default_roles'], true);
        $hasOverride = array_key_exists($key, $customOverrides);

        if ($userRole === 'admin') {
            if (is_primary_admin($userId)) {
                $isGranted = true;
            } elseif (in_array($key, ['manage_admins'], true)) {
                $isGranted = false;
                $hasOverride = false;
            } else {
                $isGranted = $hasOverride ? $customOverrides[$key] : true;
            }
        } else {
            $isGranted = $hasOverride ? $customOverrides[$key] : $isDefault;
        }

        $result[$key] = [
            'key'          => $key,
            'name'         => $perm['name'],
            'category'     => $perm['category'],
            'description'  => $perm['description'],
            'default_role' => $isDefault,
            'has_override' => $hasOverride,
            'is_granted'   => $isGranted
        ];
    }
    return $result;
}

// Set custom permission for a user
function set_user_permission_override(int $userId, string $permissionKey, bool $isGranted): bool {
    if (!isset(SYSTEM_PERMISSIONS[$permissionKey])) {
        return false;
    }
    ensure_permissions_table();
    try {
        $stmt = db()->prepare("
            INSERT INTO user_permissions (user_id, permission_key, is_granted)
            VALUES (:uid, :pkey, :granted)
            ON DUPLICATE KEY UPDATE is_granted = :granted_upd, updated_at = CURRENT_TIMESTAMP
        ");
        return $stmt->execute([
            ':uid'         => $userId,
            ':pkey'        => $permissionKey,
            ':granted'     => $isGranted ? 1 : 0,
            ':granted_upd' => $isGranted ? 1 : 0
        ]);
    } catch (PDOException $e) {
        return false;
    }
}

// Reset all custom permissions for a user back to default
function reset_user_permissions(int $userId): bool {
    ensure_permissions_table();
    try {
        $stmt = db()->prepare("DELETE FROM user_permissions WHERE user_id = :uid");
        return $stmt->execute([':uid' => $userId]);
    } catch (PDOException $e) {
        return false;
    }
}


// Recycle Bin schema for administrator-deleted accounts.
function ensure_recycle_bin_table(): void {
    static $checked = false;
    if ($checked) return;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS recycle_bin (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            entity_type VARCHAR(50) NOT NULL,
            record_id INT UNSIGNED NOT NULL,
            record_name VARCHAR(150) NULL,
            record_role VARCHAR(30) NULL,
            deleted_by INT UNSIGNED NULL,
            deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            restored_at TIMESTAMP NULL DEFAULT NULL,
            restored_by INT UNSIGNED NULL,
            status ENUM('deleted','restored') NOT NULL DEFAULT 'deleted',
            INDEX idx_rb_status(status), INDEX idx_rb_type(entity_type), INDEX idx_rb_record(record_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $checked = true;
    } catch (Exception $e) {
        error_log('AutoCare recycle bin schema error: ' . $e->getMessage());
    }
}

function move_user_to_recycle_bin(int $userId, string $name, string $role): bool {
    ensure_recycle_bin_table();
    try {
        $pdo = db();
        $u = current_user();
        $stmt = $pdo->prepare("INSERT INTO recycle_bin (entity_type, record_id, record_name, record_role, deleted_by) VALUES ('user', :rid, :name, :role, :by)");
        $stmt->execute([':rid'=>$userId, ':name'=>$name, ':role'=>$role, ':by'=>$u['id'] ?? null]);
        $del = $pdo->prepare("UPDATE users SET status='deleted', deletion_requested=0, deletion_requested_at=NULL WHERE id=:id AND is_primary_admin=0");
        $del->execute([':id'=>$userId]);
        return $del->rowCount() > 0;
    } catch (Exception $e) {
        error_log('AutoCare recycle bin delete error: ' . $e->getMessage());
        return false;
    }
}

// Additional operational tables / security schema
function ensure_extended_schema(): void {
    ensure_recycle_bin_table();
    static $checked = false;
    if ($checked) return;
    try {
        $pdo = db();
        $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_requests (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            token_expires_at TIMESTAMP NULL DEFAULT NULL,
            status ENUM('pending','approved','used','rejected','expired') NOT NULL DEFAULT 'pending',
            requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            approved_at TIMESTAMP NULL DEFAULT NULL,
            approved_by INT UNSIGNED NULL,
            used_at TIMESTAMP NULL DEFAULT NULL,
            INDEX idx_pr_status(status), INDEX idx_pr_user(user_id),
            CONSTRAINT fk_pr_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_pr_approver FOREIGN KEY(approved_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        try {
            $prCols = $pdo->query("SHOW COLUMNS FROM password_reset_requests")->fetchAll(PDO::FETCH_COLUMN, 0);
            if (!in_array('token_expires_at', $prCols, true)) {
                $pdo->exec("ALTER TABLE password_reset_requests ADD COLUMN token_expires_at TIMESTAMP NULL DEFAULT NULL AFTER token_hash");
            }
        } catch (Exception $e) {
            error_log('AutoCare password reset schema migration error: ' . $e->getMessage());
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS inventory_parts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL, part_number VARCHAR(80) NULL,
            quantity INT NOT NULL DEFAULT 0, min_quantity INT NOT NULL DEFAULT 0,
            purchase_price DECIMAL(10,2) NOT NULL DEFAULT 0, sale_price DECIMAL(10,2) NOT NULL DEFAULT 0,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_inv_name(name), INDEX idx_inv_status(status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS appointments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id INT UNSIGNED NOT NULL, vehicle_id INT UNSIGNED NOT NULL,
            appointment_date DATE NOT NULL, appointment_time TIME NOT NULL,
            service_id INT UNSIGNED NULL, notes VARCHAR(500) NULL,
            status ENUM('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending',
            created_by INT UNSIGNED NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_appt_date(appointment_date), INDEX idx_appt_customer(customer_id),
            CONSTRAINT fk_appt_customer FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            CONSTRAINT fk_appt_vehicle FOREIGN KEY(vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
            CONSTRAINT fk_appt_service FOREIGN KEY(service_id) REFERENCES services(id) ON DELETE SET NULL,
            CONSTRAINT fk_appt_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $cols=$pdo->query("SHOW COLUMNS FROM audit_logs")->fetchAll(PDO::FETCH_COLUMN,0);
        if (!in_array('old_value',$cols,true)) $pdo->exec("ALTER TABLE audit_logs ADD COLUMN old_value TEXT NULL AFTER description");
        if (!in_array('new_value',$cols,true)) $pdo->exec("ALTER TABLE audit_logs ADD COLUMN new_value TEXT NULL AFTER old_value");
        $checked=true;
    } catch (Exception $e) {}
}

function create_password_reset_request(int $userId): bool {
    ensure_extended_schema();
    ensure_notifications_table();
    try {
        $pdo=db();
        $pdo->exec("UPDATE password_reset_requests SET status='expired' WHERE user_id=".(int)$userId." AND status='pending'");
        $raw=bin2hex(random_bytes(32));
        $hash=hash('sha256',$raw);
        $st=$pdo->prepare("INSERT INTO password_reset_requests(user_id,token_hash) VALUES(:uid,:hash)");
        $st->execute([':uid'=>$userId,':hash'=>$hash]);
        $reqId=(int)$pdo->lastInsertId();
        $u=$pdo->prepare("SELECT name, username FROM users WHERE id=:id"); $u->execute([':id'=>$userId]); $usr=$u->fetch();
        $primaryId = (int)$pdo->query("SELECT id FROM users WHERE role='admin' AND is_primary_admin=1 LIMIT 1")->fetchColumn();
        $pdo->prepare("INSERT INTO notifications(user_id,target_role,title,message) VALUES(:uid,'admin','Ø·ÙØ¨ Ø§Ø³ØªØ¹Ø§Ø¯Ø© ÙÙÙØ© ÙØ±ÙØ±',:msg)")
            ->execute([':uid'=>$primaryId ?: null, ':msg'=>'Ø·ÙØ¨ Ø§ÙÙØ³ØªØ®Ø¯Ù '.($usr['name']??'').' ('.($usr['username']??'').') Ø§Ø³ØªØ¹Ø§Ø¯Ø© ÙÙÙØ© Ø§ÙÙØ±ÙØ±. Ø±ÙÙ Ø§ÙØ·ÙØ¨: '.$reqId]);
        return true;
    } catch(Exception $e){ error_log('AutoCare password reset request error: ' . $e->getMessage()); return false; }
}

function log_audit_change(string $action,string $tableName,?int $recordId,string $description='',?string $oldValue=null,?string $newValue=null): void {
    try { ensure_extended_schema(); $u=current_user(); $st=db()->prepare("INSERT INTO audit_logs(user_id,user_name,user_role,action,table_name,record_id,description,old_value,new_value,ip_address) VALUES(:uid,:un,:ur,:a,:t,:r,:d,:o,:n,:ip)"); $st->execute([':uid'=>$u['id']??null,':un'=>$u['name']??'System',':ur'=>$u['role']??'system',':a'=>$action,':t'=>$tableName,':r'=>$recordId,':d'=>$description,':o'=>$oldValue,':n'=>$newValue,':ip'=>$_SERVER['REMOTE_ADDR']??'127.0.0.1']); } catch(Exception $e) {}
}

// 11. Theme Helper
function current_theme(): string {
    if (!empty($_COOKIE['autocare_theme']) && in_array($_COOKIE['autocare_theme'], ['light', 'dark'], true)) {
        return $_COOKIE['autocare_theme'];
    }
    return 'dark'; // Default theme
}

// 11. Ensure Notifications Table Exists
function ensure_notifications_table(): void {
    static $checked = false;
    if ($checked) return;
    try {
        db()->exec("
            CREATE TABLE IF NOT EXISTS `notifications` (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `user_id` INT UNSIGNED NULL,
              `target_role` ENUM('admin', 'employee', 'all_staff', 'customer') NOT NULL DEFAULT 'all_staff',
              `title` VARCHAR(150) NOT NULL,
              `message` TEXT NOT NULL,
              `customer_name` VARCHAR(120) NULL,
              `customer_phone` VARCHAR(30) NULL,
              `amount` DECIMAL(10, 2) NULL,
              `payment_method` VARCHAR(50) NULL,
              `invoice_id` INT UNSIGNED NULL,
              `is_read` TINYINT(1) NOT NULL DEFAULT 0,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              INDEX `idx_notif_role` (`target_role`),
              INDEX `idx_notif_read` (`is_read`),
              INDEX `idx_notif_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        $checked = true;
    } catch (Exception $e) {
        // Table may already exist or DB restricted
    }
}

// 12. Ensure Default Maintenance Services (12 Standard Services with Fixed Catalog Prices)
function ensure_default_services(): void {
    static $checked = false;
    if ($checked) return;
    try {
        $pdo = db();
        $count = (int)$pdo->query("SELECT COUNT(*) FROM services")->fetchColumn();
        if ($count < 10) {
            $defaultServices = [
                ['ÙØ­Øµ Ø´Ø§ÙÙ ÙÙØ³ÙØ§Ø±Ø© ÙØ§ÙÙÙØ¨ÙÙØªØ±', 'ÙØ­Øµ ÙØ§ÙÙ ÙØ¬ÙÙØ¹ Ø§ÙØ­Ø³Ø§Ø³Ø§Øª ÙÙÙØ¨ÙÙØªØ± Ø§ÙÙØ­Ø±Ù ÙØ§ÙÙÙØ± ÙØ§ÙÙÙØ±Ø¨Ø§Ø¡', 150.00],
                ['ØªØºÙÙØ± Ø²ÙØª Ø§ÙÙØ­Ø±Ù ÙØ¹ Ø§ÙÙÙØªØ± Ø§ÙØ£ØµÙÙ', 'ØªØ¨Ø¯ÙÙ Ø²ÙØª Ø§ÙÙØ­Ø±Ù Ø§ÙØªØ®ÙÙÙÙ Ø¨Ø§ÙÙØ§ÙÙ ÙØ¹ ÙÙØªØ± ÙÙØ§ÙØ© Ø£ØµÙÙ', 220.00],
                ['ØµÙØ§ÙØ© ÙØªØ¨Ø¯ÙÙ ÙØ­ÙØ§Øª Ø§ÙÙØ±Ø§ÙÙ Ø§ÙØ£ÙØ§ÙÙØ©', 'Ø§Ø³ØªØ¨Ø¯Ø§Ù ÙØ­ÙØ§Øª Ø§ÙÙØ±Ø§ÙÙ Ø§ÙØ£ÙØ§ÙÙØ© ÙÙØ­Øµ ÙØ³ØªÙÙ Ø²ÙØª Ø§ÙÙØ±Ø§ÙÙ', 180.00],
                ['ØµÙØ§ÙØ© ÙØªØ¨Ø¯ÙÙ ÙØ­ÙØ§Øª Ø§ÙÙØ±Ø§ÙÙ Ø§ÙØ®ÙÙÙØ©', 'Ø§Ø³ØªØ¨Ø¯Ø§Ù ÙØ­ÙØ§Øª Ø§ÙÙØ±Ø§ÙÙ Ø§ÙØ®ÙÙÙØ© ÙÙØ­Øµ Ø¬ÙØ¨ Ø§ÙÙÙÙØ¨Ø±Ø§Øª', 160.00],
                ['Ø®Ø±Ø· ÙÙØ¨Ø§Øª Ø§ÙÙØ±Ø§ÙÙ ÙÙÙØ²Ø§Ù Ø¯ÙÙÙ', 'Ø®Ø±Ø· Ø§ÙÙÙØ¨Ø§Øª Ø§ÙØ£ÙØ§ÙÙØ© ÙØ§ÙØ®ÙÙÙØ© Ø¨ÙÙÙÙØ© ÙÙØ²Ø± Ø¯ÙÙÙØ© ÙÙÙØ¹ Ø§ÙØ±Ø¬Ø©', 120.00],
                ['ÙØ­Øµ ÙØªØ¹Ø¨Ø¦Ø© ØºØ§Ø² ÙÙÙÙ Ø§ÙØ³ÙØ§Ø±Ø© ÙØ¹ ØªÙØ¸ÙÙ Ø§ÙÙÙØªØ±', 'ØªÙØ±ÙØº ÙØªØ¹Ø¨Ø¦Ø© ÙØ±ÙÙÙ Ø£ØµÙÙ ÙÙØ­Øµ Ø§ÙØªØ³Ø±ÙØ¨ ÙØ¹ ØªÙØ¸ÙÙ ÙÙØªØ± Ø§ÙÙÙÙÙ', 200.00],
                ['ØµÙØ§ÙØ© Ø¯ÙØ±ÙØ© 10,000 ÙÙ (Ø¨ÙØ§Ø¬ÙØ ÙÙØ§ØªØ±Ø Ø³ÙØ§Ø¦Ù)', 'ØµÙØ§ÙØ© Ø¯ÙØ±ÙØ© Ø´Ø§ÙÙØ© ØªØ´ÙÙ Ø§ÙØ¨ÙØ§Ø¬ÙØ ÙÙØªØ± Ø§ÙÙÙØ§Ø¡Ø ÙÙØ­Øµ ÙØ§ÙØ© Ø§ÙØ³ÙØ§Ø¦Ù', 350.00],
                ['ÙØ²Ù Ø£Ø°Ø±Ø¹Ø© ÙÙÙØ²Ø§Ù ÙÙØ²Ø± ÙÙØ¹Ø¬ÙØ§Øª', 'Ø¶Ø¨Ø· Ø²ÙØ§ÙØ§ Ø§ÙØ¹Ø¬ÙØ§Øª ÙØ§ÙÙÙØµØ§Øª ÙØ§ÙØ£Ø°Ø±Ø¹Ø© Ø¨Ø¬ÙØ§Ø² Ø§ÙÙÙØ²Ø± Ø«ÙØ§Ø«Ù Ø§ÙØ£Ø¨Ø¹Ø§Ø¯', 100.00],
                ['ØªØºÙÙØ± Ø³Ø§Ø¦Ù ÙØ§ÙÙ Ø§ÙØ­Ø±ÙØ© (Ø²ÙØª Ø§ÙÙÙØ±) ÙØ¹ Ø§ÙÙÙØªØ±', 'Ø§Ø³ØªØ¨Ø¯Ø§Ù Ø²ÙØª Ø§ÙÙÙØ± Ø§ÙØ£ÙØªÙÙØ§ØªÙÙÙ ÙØ¹ ÙÙØªØ± Ø§ÙÙÙØ± ÙØªÙØ¸ÙÙ Ø§ÙÙØ§Ø±ØªÙØ±', 400.00],
                ['ØªØ¨Ø¯ÙÙ Ø¨Ø·Ø§Ø±ÙØ© Ø§ÙØ³ÙØ§Ø±Ø© ÙØ¹ ÙØ­Øµ Ø§ÙØ¯ÙÙØ§ÙÙ', 'ØªØ±ÙÙØ¨ Ø¨Ø·Ø§Ø±ÙØ© Ø¬Ø¯ÙØ¯Ø© ÙÙØ­Øµ ÙÙØ§Ø¡Ø© Ø´Ø­Ù Ø§ÙØ¯ÙÙØ§ÙÙ ÙØ§ÙÙÙØ±Ø¨Ø§Ø¡', 320.00],
                ['ØªÙØ¸ÙÙ Ø¨Ø®Ø§Ø®Ø§Øª Ø§ÙÙÙÙØ¯ ÙØºØ±ÙØ© Ø§ÙØ§Ø­ØªØ±Ø§Ù', 'ØªÙØ¸ÙÙ Ø§ÙØ¨Ø®Ø§Ø®Ø§Øª Ø¨Ø¬ÙØ§Ø² Ø§ÙÙÙØ¬Ø§Øª Ø§ÙØµÙØªÙØ© ÙØªÙØ¸ÙÙ Ø¨ÙØ§Ø¨Ø© Ø§ÙÙÙØ§Ø¡', 250.00],
                ['ÙØ­Øµ ÙØªØºÙÙØ± Ø³Ø§Ø¦Ù ØªØ¨Ø±ÙØ¯ Ø§ÙØ±Ø¯ÙØªØ±', 'ØªÙØ±ÙØº Ø¯ÙØ±Ø© Ø§ÙØªØ¨Ø±ÙØ¯ ÙØªØ¹Ø¨Ø¦Ø© ÙØ§Ø¡ Ø±Ø¯ÙØªØ± Ø£ØµÙÙ ÙØ§ÙØ¹ ÙÙØµØ¯Ø£ ÙØ§ÙØºÙÙØ§Ù', 140.00]
            ];

            $ins = $pdo->prepare("
                INSERT INTO services (name, description, price, status)
                VALUES (:name, :desc, :price, 'active')
            ");

            foreach ($defaultServices as $srv) {
                // Check if already exists by name
                $chk = $pdo->prepare("SELECT id FROM services WHERE name = :name LIMIT 1");
                $chk->execute([':name' => $srv[0]]);
                if (!$chk->fetchColumn()) {
                    $ins->execute([
                        ':name'  => $srv[0],
                        ':desc'  => $srv[1],
                        ':price' => $srv[2]
                    ]);
                }
            }
        }
        $checked = true;
    } catch (Exception $e) {}
}

// 13. Notifications Helpers
function add_payment_notification(string $customerName, string $customerPhone, float $amount, string $paymentMethod, ?int $invoiceId = null): bool {
    ensure_notifications_table();
    try {
        $pdo = db();
        $title = "Ø¹ÙÙÙØ© Ø¯ÙØ¹ Ø¬Ø¯ÙØ¯Ø© ÙÙ Ø§ÙØ¹ÙÙÙ ({$customerName})";
        $methodLabel = match($paymentMethod) {
            'card' => 'ÙØ¯Ù / Ø¨Ø·Ø§ÙØ© Ø§Ø¦ØªÙØ§Ù',
            'bank_transfer' => 'ØªØ­ÙÙÙ Ø¨ÙÙÙ',
            default => 'ÙÙØ¯Ø§Ù'
        };
        $message = "ÙØ§Ù Ø§ÙØ¹ÙÙÙ {$customerName} (Ø¬ÙØ§Ù: {$customerPhone}) Ø¨Ø³Ø¯Ø§Ø¯ ÙØ¨ÙØº " . format_money($amount) . " Ø¹Ø¨Ø± {$methodLabel}.";

        $stmt = $pdo->prepare("
            INSERT INTO notifications (target_role, title, message, customer_name, customer_phone, amount, payment_method, invoice_id, is_read)
            VALUES ('all_staff', :title, :msg, :cname, :cphone, :amt, :meth, :invid, 0)
        ");
        return $stmt->execute([
            ':title'  => $title,
            ':msg'    => $message,
            ':cname'  => $customerName,
            ':cphone' => $customerPhone,
            ':amt'    => $amount,
            ':meth'   => $methodLabel,
            ':invid'  => $invoiceId
        ]);
    } catch (Exception $e) {
        return false;
    }
}

function get_unread_notifications(?int $userId = null, string $role = 'admin'): array {
    ensure_notifications_table();
    try {
        $pdo = db();
        if ($role === 'customer') {
            return []; // Notifications are for staff/admin when customer pays
        }
        $stmt = $pdo->prepare("
            SELECT * FROM notifications
            WHERE is_read = 0
              AND (target_role = 'all_staff' OR target_role = :role)
              AND (user_id IS NULL OR user_id = :uid)
            ORDER BY id DESC LIMIT 15
        ");
        $stmt->execute([':role' => $role, ':uid' => $userId]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

function mark_notification_read(int $notifId): bool {
    ensure_notifications_table();
    try {
        $u = current_user();
        $stmt = db()->prepare("UPDATE notifications SET is_read = 1 WHERE id = :id AND (user_id IS NULL OR user_id = :uid)");
        return $stmt->execute([':id' => $notifId, ':uid' => $u['id'] ?? 0]);
    } catch (Exception $e) {
        return false;
    }
}

// 14. Format Currency & Status
function format_money(float|int|string|null $amount): string {
    return number_format((float)($amount ?? 0), 2) . ' Ø±.Ø³';
}

function status_badge(string $status): string {
    $badges = [
        'new'         => ['class' => 'badge-info',    'label' => 'Ø¬Ø¯ÙØ¯'],
        'inspecting'  => ['class' => 'badge-warning', 'label' => 'ÙÙØ¯ Ø§ÙÙØ­Øµ'],
        'in_progress' => ['class' => 'badge-primary', 'label' => 'ÙÙØ¯ Ø§ÙØµÙØ§ÙØ©'],
        'completed'   => ['class' => 'badge-success', 'label' => 'ÙÙØªÙÙ'],
        'delivered'   => ['class' => 'badge-dark',    'label' => 'ØªÙ Ø§ÙØªØ³ÙÙÙ'],
        'cancelled'   => ['class' => 'badge-danger',  'label' => 'ÙÙØºÙ'],
        'active'      => ['class' => 'badge-success', 'label' => 'ÙØ´Ø·'],
        'inactive'    => ['class' => 'badge-danger',  'label' => 'ÙØ¹Ø·Ù'],
        'pending'     => ['class' => 'badge-warning', 'label' => 'Ø¨Ø§ÙØªØ¸Ø§Ø± Ø§ÙÙÙØ§ÙÙØ©'],
        'pending_delete' => ['class' => 'badge-warning', 'label' => 'Ø·ÙØ¨ Ø­Ø°Ù'],
        'deleted'    => ['class' => 'badge-secondary', 'label' => 'ÙÙ Ø³ÙØ© Ø§ÙÙØ­Ø°ÙÙØ§Øª'],
        'paid'        => ['class' => 'badge-success', 'label' => 'ÙØ¯ÙÙØ¹ Ø¨Ø§ÙÙØ§ÙÙ'],
        'partial'     => ['class' => 'badge-warning', 'label' => 'ØªÙ ØªØ³ÙÙÙ Ø¬Ø²Ø¡ ÙÙ Ø§ÙÙØ¨ÙØº'],
        'unpaid'      => ['class' => 'badge-danger',  'label' => 'ØºÙØ± ÙØ¯ÙÙØ¹'],
    ];

    $item = $badges[$status] ?? ['class' => 'badge-secondary', 'label' => $status];
    return '<span class="badge ' . $item['class'] . '">' . htmlspecialchars($item['label']) . '</span>';
}

// 15. Ensure Audit Logs Table and Schema Compatibility
function ensure_audit_logs_table(): void {
    static $checked = false;
    if ($checked) return;
    try {
        $pdo = db();
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `audit_logs` (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `user_id` INT UNSIGNED NULL,
              `user_name` VARCHAR(100) NULL,
              `user_role` VARCHAR(50) NULL,
              `action` VARCHAR(50) NOT NULL,
              `table_name` VARCHAR(50) NOT NULL,
              `record_id` INT UNSIGNED NULL,
              `description` TEXT NULL,
              `ip_address` VARCHAR(45) NULL,
              `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              INDEX `idx_audit_table` (`table_name`),
              INDEX `idx_audit_action` (`action`),
              INDEX `idx_audit_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        // Ensure action column supports all action types (modify from old ENUM to VARCHAR(50) seamlessly if needed)
        try {
            $pdo->exec("ALTER TABLE `audit_logs` MODIFY COLUMN `action` VARCHAR(50) NOT NULL");
        } catch (Exception $alterEx) {}
        $checked = true;
    } catch (Exception $e) {
        // Table may already exist or DB restricted
    }
}

// 16. Audit Logging Helper
function log_audit(string $action, string $tableName, ?int $recordId = null, string $description = ''): void {
    try {
        ensure_audit_logs_table();
        $pdo = db();
        $user = current_user();
        $userId = $user ? $user['id'] : null;
        $userName = $user ? $user['name'] : 'System';
        $userRole = $user ? $user['role'] : 'system';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (user_id, user_name, user_role, action, table_name, record_id, description, ip_address)
            VALUES (:uid, :uname, :urole, :act, :tbl, :rec, :desc, :ip)
        ");
        $stmt->execute([
            ':uid'   => $userId,
            ':uname' => $userName,
            ':urole' => $userRole,
            ':act'   => $action,
            ':tbl'   => $tableName,
            ':rec'   => $recordId,
            ':desc'  => $description,
            ':ip'    => $ip
        ]);
    } catch (Exception $e) {
        error_log("Audit log failed: " . $e->getMessage());
    }
}


function ensure_user_account_schema(): void {
    static $checked = false;
    if ($checked) return;
    try {
        $pdo = db();
        $columns = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN, 0);
        if (!in_array('is_primary_admin', $columns, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN is_primary_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER role");
        }
        if (!in_array('deletion_requested', $columns, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN deletion_requested TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
        }
        if (!in_array('deletion_requested_at', $columns, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN deletion_requested_at TIMESTAMP NULL DEFAULT NULL AFTER deletion_requested");
        }
        try {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN status ENUM('active','inactive','pending','pending_delete','deleted') NOT NULL DEFAULT 'active'");
        } catch (Exception $e) {}
        // Preserve the original/oldest admin as the primary admin if this is an existing database.
        $pdo->exec("UPDATE users SET is_primary_admin = 1 WHERE role = 'admin' AND id = (SELECT min_id FROM (SELECT MIN(id) AS min_id FROM users WHERE role = 'admin') x) AND is_primary_admin = 0");
        $checked = true;
    } catch (Exception $e) {
        // The SQL package contains the same schema for fresh installations.
    }
}

ensure_user_account_schema();

