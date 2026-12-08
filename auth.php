<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
start_api_session();

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        $user = require_login();
        json_out(['user' => $user]);

    case 'POST':
        $data = request_json();
        $username = trim((string)($data['username'] ?? ''));
        $password = (string)($data['password'] ?? '');
        if ($username === '' || $password === '') {
            json_out(['error' => 'Username and password are required'], 422);
        }

        $stmt = db()->prepare('SELECT id, name, username, password_hash, role FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            json_out(['error' => 'Invalid username or password'], 401);
        }

        session_regenerate_id(true);
        unset($user['password_hash']);
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'username' => $user['username'],
            'role' => $user['role'],
        ];
        json_out(['user' => $_SESSION['user']]);

    case 'DELETE':
        require_login();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
        json_out(['ok' => true]);

    default:
        method_not_allowed(['GET', 'POST', 'DELETE']);
}
