
<?php

date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

define('APP_NAME', 'WORKPOINT');
define('APP_TAGLINE', 'WORKFORCE INTELLIGENCE PLATFORM');
define('APP_URL', '/WorkPoint');
define('APP_ROOT', dirname(__DIR__));

define('DB_HOST', 'localhost');
define('DB_NAME', 'workpoint_db');
define('DB_USER', 'root');
define('DB_PASS', '');

define('APP_TIMEZONE', 'Asia/Manila');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log('WORKPOINT DATABASE ERROR: ' . $e->getMessage());
    http_response_code(500);
    exit('WORKPOINT is temporarily unable to connect to the database.');
}

function db(): mysqli {
    global $conn;
    return $conn;
}

function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void {
    header('Location: ' . APP_URL . '/' . ltrim($path, '/'));
    exit;
}

function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool {
    return isset($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

function currentUser(): ?array {
    return $_SESSION['user'] ?? null;
}

function isLoggedIn(): bool {
    return isset($_SESSION['user']['id']);
}

function currentUserId(): ?int {
    return isset($_SESSION['user']['id'])
        ? (int)$_SESSION['user']['id']
        : null;
}

function isAdmin(): bool {
    return ($_SESSION['user']['role'] ?? '') === 'admin';
}

function isEmployee(): bool {
    return ($_SESSION['user']['role'] ?? '') === 'employee';
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        redirect('login.php');
    }
}

function requireAdmin(): void {
    requireLogin();

    if (!isAdmin()) {
        redirect('employee/dashboard.php');
    }
}

function requireEmployee(): void {
    requireLogin();

    if (!isEmployee()) {
        redirect('admin/dashboard.php');
    }
}

function logActivity(
    string $action,
    string $module,
    string $description = ''
): void {
    $userId = currentUserId();
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

    $stmt = db()->prepare(
        "INSERT INTO activity_logs
        (user_id, action, module, description, ip_address)
        VALUES (?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        'issss',
        $userId,
        $action,
        $module,
        $description,
        $ipAddress
    );

    $stmt->execute();
    $stmt->close();
}

function setFlashMessage(string $message, string $type = 'success'): void {
    $_SESSION['flash_message'] = [
        'message' => $message,
        'type' => $type
    ];
}

function getFlashMessage(): ?array {
    if (!isset($_SESSION['flash_message'])) {
        return null;
    }

    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);

    return $message;
}

function formatDate(?string $date): string {
    return empty($date) ? '—' : date('M d, Y', strtotime($date));
}

function formatTime(?string $time): string {
    return empty($time) ? '—' : date('h:i A', strtotime($time));
}

function formatDateTime(?string $datetime): string {
    return empty($datetime)
        ? '—'
        : date('M d, Y • h:i A', strtotime($datetime));
}

function getInitials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }

    return $initials ?: 'WP';
}
