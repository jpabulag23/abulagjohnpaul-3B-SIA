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
            $where = ' WHERE name LIKE ? OR description LIKE ?';
            $params = ['%' . $query . '%', '%' . $query . '%'];
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM expense_categories' . $where);
        $count->execute($params);
        $stmt = $pdo->prepare('SELECT id, name, description FROM expense_categories' . $where . ' ORDER BY name LIMIT ? OFFSET ?');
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
        $name = required_text($data, 'name', 150);
        $description = required_text($data, 'description', 500, true);
        $stmt = $pdo->prepare('INSERT INTO expense_categories (name, description) VALUES (?, ?)');
        $stmt->execute([$name, $description]);
        json_out(['id' => (int)$pdo->lastInsertId(), 'name' => $name, 'description' => $description], 201);

    case 'PUT':
        require_role(['custodian']);
        $id = request_id();
        $data = request_json();
        $name = required_text($data, 'name', 150);
        $description = required_text($data, 'description', 500, true);
        $exists = $pdo->prepare('SELECT id FROM expense_categories WHERE id = ?');
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) json_out(['error' => 'Category not found'], 404);
        $pdo->prepare('UPDATE expense_categories SET name = ?, description = ? WHERE id = ?')->execute([$name, $description, $id]);
        json_out(['ok' => true]);

    case 'DELETE':
        require_role(['custodian']);
        $id = request_id();
        try {
            $stmt = $pdo->prepare('DELETE FROM expense_categories WHERE id = ?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() === 0) json_out(['error' => 'Category not found'], 404);
        } catch (PDOException $error) {
            if (is_database_conflict($error)) json_out(['error' => 'Category is used by one or more vouchers'], 409);
            throw $error;
        }
        json_out(['ok' => true]);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}
