
<?php

require_once __DIR__ . '/config.php';

function authenticateUser(string $email, string $password): array
{
    $email = trim($email);

    if ($email === '' || $password === '') {
        return [
            'success' => false,
            'message' => 'Please enter your email and password.'
        ];
    }

    $stmt = db()->prepare(
        "SELECT id, name, email, password, role, status
         FROM users
         WHERE email = ?
         LIMIT 1"
    );

    $stmt->bind_param('s', $email);
    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user || !password_verify($password, $user['password'])) {
        return [
            'success' => false,
            'message' => 'Invalid email or password.'
        ];
    }

    if ($user['status'] !== 'active') {
        return [
            'success' => false,
            'message' => 'Your account is inactive. Please contact the administrator.'
        ];
    }

    if (!in_array($user['role'], ['admin', 'employee'], true)) {
        return [
            'success' => false,
            'message' => 'Your account role is not authorized.'
        ];
    }

    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role']
    ];

    $update = db()->prepare(
        "UPDATE users SET last_login = NOW() WHERE id = ?"
    );

    $update->bind_param('i', $user['id']);
    $update->execute();
    $update->close();

    logActivity(
        'Login',
        'Authentication',
        'User logged in to WorkPoint.'
    );

    return [
        'success' => true,
        'message' => 'Login successful.',
        'role' => $user['role']
    ];
}

function logoutUser(): void
{
    if (isLoggedIn()) {
        logActivity(
            'Logout',
            'Authentication',
            'User logged out of WorkPoint.'
        );
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

function redirectByRole(): void
{
    if (!isLoggedIn()) {
        redirect('login.php');
    }

    if (isAdmin()) {
        redirect('admin/dashboard.php');
    }

    if (isEmployee()) {
        redirect('employee/dashboard.php');
    }

    redirect('login.php');
}
