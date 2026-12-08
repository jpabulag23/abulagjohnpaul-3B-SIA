<?php
// Authenticated diagnostic: "db": "ok" means PHP can reach your database.
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_role(['custodian', 'approver']);
        db()->query('SELECT 1');
        json_out(['api' => 'ok', 'db' => 'ok', 'php' => PHP_VERSION, 'time' => date('c')]);

    default:
        method_not_allowed(['GET']);
}
