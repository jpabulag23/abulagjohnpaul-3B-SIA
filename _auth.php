<?php
declare(strict_types=1);

require_once __DIR__ . '/_db.php';

function start_api_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function current_user(): ?array {
    start_api_session();
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function require_login(): array {
    $user = current_user();
    if (!$user) json_out(['error' => 'Authentication required'], 401);
    return $user;
}

function require_role(array $roles): array {
    $user = require_login();
    if (!in_array($user['role'] ?? '', $roles, true)) {
        json_out(['error' => 'You do not have permission to perform this action'], 403);
    }
    return $user;
}
