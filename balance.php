<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_role(['custodian', 'approver']);
        $totals = fund_totals();
        json_out([
            'fund' => $totals['fund'],
            'spent' => $totals['spent'],
            'balance' => $totals['balance'],
            'alert' => [
                'threshold_percent' => 20,
                'active' => $totals['low_balance'],
                'message' => $totals['low_balance'] ? 'Balance is below 20% of the total fund' : null,
            ],
        ]);

    default:
        method_not_allowed(['GET']);
}
