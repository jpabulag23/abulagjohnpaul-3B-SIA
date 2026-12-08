<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
$pdo = db();

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_role(['custodian', 'approver']);
        [$page, $limit, $query, $offset] = page_options();
        $where = '';
        $params = [];
        if ($query !== '') {
            $where = ' WHERE remarks LIKE ? OR date LIKE ?';
            $params = ['%' . $query . '%', '%' . $query . '%'];
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM replenishments' . $where);
        $count->execute($params);
        $stmt = $pdo->prepare(
            'SELECT r.id, r.amount, r.date, r.remarks, r.created_by, u.name AS created_by_name
             FROM replenishments r JOIN users u ON u.id = r.created_by' .
             ($where === '' ? '' : ' WHERE r.remarks LIKE ? OR r.date LIKE ?') .
             ' ORDER BY r.date DESC, r.id DESC LIMIT ? OFFSET ?'
        );
        foreach ($params as $index => $value) $stmt->bindValue($index + 1, $value);
        $stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        json_out([
            'data' => $stmt->fetchAll(),
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int)$count->fetchColumn()],
        ]);

    case 'POST':
        require_role(['custodian']);
        $data = request_json();
        $amount = amount_value($data['amount'] ?? null);
        $date = date_value($data['date'] ?? '');
        $remarks = required_text($data, 'remarks', 500, true);
        $pdo->beginTransaction();
        try {
            lock_fund();
            $stmt = $pdo->prepare('INSERT INTO replenishments (amount, date, remarks, created_by) VALUES (?, ?, ?, ?)');
            $stmt->execute([$amount['value'], $date, $remarks, current_user()['id']]);
            $id = (int)$pdo->lastInsertId();
            $pdo->commit();
            json_out(['id' => $id, 'amount' => $amount['value'], 'date' => $date, 'remarks' => $remarks], 201);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }

    case 'PUT':
        require_role(['custodian']);
        $id = request_id();
        $data = request_json();
        $amount = amount_value($data['amount'] ?? null);
        $date = date_value($data['date'] ?? '');
        $remarks = required_text($data, 'remarks', 500, true);
        $pdo->beginTransaction();
        try {
            lock_fund();
            $stmt = $pdo->prepare('SELECT amount FROM replenishments WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $current = $stmt->fetch();
            if (!$current) {
                $pdo->rollBack();
                json_out(['error' => 'Replenishment not found'], 404);
            }
            $totals = fund_totals();
            $newBalance = $totals['balance_cents'] - database_amount_cents((string)$current['amount']) + $amount['cents'];
            if ($newBalance < 0) {
                $pdo->rollBack();
                json_out(['error' => 'This change would make the fund balance negative'], 409);
            }
            $pdo->prepare('UPDATE replenishments SET amount = ?, date = ?, remarks = ? WHERE id = ?')
                ->execute([$amount['value'], $date, $remarks, $id]);
            $pdo->commit();
            json_out(['ok' => true]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }

    case 'DELETE':
        require_role(['custodian']);
        $id = request_id();
        $pdo->beginTransaction();
        try {
            lock_fund();
            $stmt = $pdo->prepare('SELECT amount FROM replenishments WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $current = $stmt->fetch();
            if (!$current) {
                $pdo->rollBack();
                json_out(['error' => 'Replenishment not found'], 404);
            }
            $totals = fund_totals();
            if ($totals['balance_cents'] < database_amount_cents((string)$current['amount'])) {
                $pdo->rollBack();
                json_out(['error' => 'Deleting this replenishment would make the fund balance negative'], 409);
            }
            $pdo->prepare('DELETE FROM replenishments WHERE id = ?')->execute([$id]);
            $pdo->commit();
            json_out(['ok' => true]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}
