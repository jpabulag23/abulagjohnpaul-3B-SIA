<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_role(['approver']);
        $stmt = db()->query(
            "SELECT c.id AS category_id, c.name AS category,
                    COALESCE(SUM(CASE WHEN v.status <> 'rejected' THEN v.amount ELSE 0 END), 0.00) AS total,
                    COALESCE(SUM(CASE WHEN v.status = 'approved' THEN v.amount ELSE 0 END), 0.00) AS approved_total,
                    COALESCE(SUM(CASE WHEN v.status = 'pending' THEN v.amount ELSE 0 END), 0.00) AS pending_total,
                    SUM(CASE WHEN v.status <> 'rejected' THEN 1 ELSE 0 END) AS voucher_count
             FROM expense_categories c
             LEFT JOIN vouchers v ON v.category_id = c.id
             GROUP BY c.id, c.name
             ORDER BY c.name"
        );
        json_out(['data' => $stmt->fetchAll()]);

    default:
        method_not_allowed(['GET']);
}
