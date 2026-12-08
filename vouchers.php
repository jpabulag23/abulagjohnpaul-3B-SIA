<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';
$pdo = db();

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_role(['custodian', 'approver']);
        [$page, $limit, $query, $offset] = page_options();
        $conditions = [];
        $params = [];
        if ($query !== '') {
            $conditions[] = '(v.purpose LIKE ? OR c.name LIKE ?)';
            $params[] = '%' . $query . '%';
            $params[] = '%' . $query . '%';
        }
        $status = $_GET['status'] ?? '';
        if (!is_string($status)) json_out(['error' => 'Status must be text'], 422);
        $status = trim($status);
        if ($status !== '') {
            if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
                json_out(['error' => 'Status must be pending, approved, or rejected'], 422);
            }
            $conditions[] = 'v.status = ?';
            $params[] = $status;
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $count = $pdo->prepare(
            'SELECT COUNT(*) FROM vouchers v JOIN expense_categories c ON c.id = v.category_id' . $where
        );
        $count->execute($params);
        $stmt = $pdo->prepare(
            'SELECT v.id, v.category_id, c.name AS category, v.amount, v.purpose, v.receipt, v.status,
                    v.created_by, creator.name AS created_by_name, v.approved_by, approver.name AS approved_by_name, v.created_at
             FROM vouchers v
             JOIN expense_categories c ON c.id = v.category_id
             JOIN users creator ON creator.id = v.created_by
             LEFT JOIN users approver ON approver.id = v.approved_by' . $where . '
             ORDER BY v.created_at DESC, v.id DESC LIMIT ? OFFSET ?'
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
        $action = $_GET['action'] ?? '';
        if (!is_string($action)) json_out(['error' => 'Action must be text'], 400);
        $action = trim($action);
        if ($action === 'approve' || $action === 'reject') {
            $user = require_role(['approver']);
            $id = request_id();
            $pdo->beginTransaction();
            try {
                lock_fund();
                $stmt = $pdo->prepare('SELECT amount, status FROM vouchers WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $voucher = $stmt->fetch();
                if (!$voucher) {
                    $pdo->rollBack();
                    json_out(['error' => 'Voucher not found'], 404);
                }
                if ($voucher['status'] !== 'pending') {
                    $pdo->rollBack();
                    json_out(['error' => 'Only pending vouchers can be reviewed'], 409);
                }
                if ($action === 'approve' && database_amount_cents((string)$voucher['amount']) <= APPROVAL_THRESHOLD_CENTS) {
                    $pdo->rollBack();
                    json_out(['error' => 'Only vouchers above the approval threshold require approver approval'], 409);
                }

                if ($action === 'approve') {
                    $pdo->prepare("UPDATE vouchers SET status = 'approved', approved_by = ? WHERE id = ?")->execute([$user['id'], $id]);
                } else {
                    $pdo->prepare("UPDATE vouchers SET status = 'rejected', approved_by = NULL WHERE id = ?")->execute([$id]);
                }
                $pdo->commit();
                json_out(['ok' => true, 'status' => $action === 'approve' ? 'approved' : 'rejected']);
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $error;
            }
        }
        if ($action !== '') json_out(['error' => 'Action must be approve or reject'], 400);

        require_role(['custodian']);
        $data = request_json();
        $categoryId = filter_var($data['category_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$categoryId || $categoryId < 1) json_out(['error' => 'A valid category_id is required'], 422);
        $amount = amount_value($data['amount'] ?? null);
        $purpose = required_text($data, 'purpose', 500);
        $receipt = required_text($data, 'receipt', 255, true);
        $category = $pdo->prepare('SELECT id FROM expense_categories WHERE id = ?');
        $category->execute([$categoryId]);
        if (!$category->fetchColumn()) json_out(['error' => 'Category not found'], 422);

        $pdo->beginTransaction();
        try {
            $totals = lock_fund_and_get_totals();
            if ($amount['cents'] > $totals['balance_cents']) {
                $pdo->rollBack();
                json_out(['error' => 'Voucher would make the fund balance negative'], 409);
            }
            $status = $amount['cents'] > APPROVAL_THRESHOLD_CENTS ? 'pending' : 'approved';
            $stmt = $pdo->prepare('INSERT INTO vouchers (category_id, amount, purpose, receipt, status, created_by) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$categoryId, $amount['value'], $purpose, $receipt, $status, current_user()['id']]);
            $id = (int)$pdo->lastInsertId();
            $pdo->commit();
            json_out(['id' => $id, 'category_id' => $categoryId, 'amount' => $amount['value'], 'purpose' => $purpose, 'receipt' => $receipt, 'status' => $status], 201);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }

    case 'PUT':
        require_role(['custodian']);
        $id = request_id();
        $data = request_json();
        $categoryId = filter_var($data['category_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$categoryId || $categoryId < 1) json_out(['error' => 'A valid category_id is required'], 422);
        $amount = amount_value($data['amount'] ?? null);
        $purpose = required_text($data, 'purpose', 500);
        $receipt = required_text($data, 'receipt', 255, true);
        $category = $pdo->prepare('SELECT id FROM expense_categories WHERE id = ?');
        $category->execute([$categoryId]);
        if (!$category->fetchColumn()) json_out(['error' => 'Category not found'], 422);

        $pdo->beginTransaction();
        try {
            lock_fund();
            $stmt = $pdo->prepare('SELECT amount, status FROM vouchers WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $current = $stmt->fetch();
            if (!$current) {
                $pdo->rollBack();
                json_out(['error' => 'Voucher not found'], 404);
            }
            $totals = fund_totals();
            if ($current['status'] !== 'rejected') {
                $totals['balance_cents'] += database_amount_cents((string)$current['amount']);
            }
            if ($amount['cents'] > $totals['balance_cents']) {
                $pdo->rollBack();
                json_out(['error' => 'Voucher would make the fund balance negative'], 409);
            }
            $status = $amount['cents'] > APPROVAL_THRESHOLD_CENTS ? 'pending' : 'approved';
            $pdo->prepare('UPDATE vouchers SET category_id = ?, amount = ?, purpose = ?, receipt = ?, status = ?, approved_by = NULL WHERE id = ?')
                ->execute([$categoryId, $amount['value'], $purpose, $receipt, $status, $id]);
            $pdo->commit();
            json_out(['ok' => true, 'status' => $status]);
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
            $stmt = $pdo->prepare('DELETE FROM vouchers WHERE id = ?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                json_out(['error' => 'Voucher not found'], 404);
            }
            $pdo->commit();
            json_out(['ok' => true]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}
