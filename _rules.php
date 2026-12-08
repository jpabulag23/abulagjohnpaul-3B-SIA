<?php
declare(strict_types=1);

require_once __DIR__ . '/_db.php';

const APPROVAL_THRESHOLD_CENTS = 50000;

function request_json(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($data)) json_out(['error' => 'Request body must be a JSON object'], 400);
    return $data;
}

function request_id(): int {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if (!$id || $id < 1) json_out(['error' => 'A valid id is required'], 400);
    return $id;
}

function required_text(array $data, string $key, int $maxLength, bool $nullable = false): ?string {
    $raw = $data[$key] ?? '';
    if ($nullable && $raw === null) return null;
    if (!is_string($raw)) {
        json_out(['error' => ucfirst($key) . ' must be text'], 422);
    }
    $value = trim($raw);
    if ($nullable && $value === '') return null;
    if ($value === '' || mb_strlen($value) > $maxLength) {
        json_out(['error' => ucfirst($key) . ' is required (max ' . $maxLength . ' characters)'], 422);
    }
    return $value;
}

function amount_value($value): array {
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        json_out(['error' => 'Amount must be a positive number with up to 2 decimal places'], 422);
    }

    $text = trim((string)$value);
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $text) || (float)$text <= 0) {
        json_out(['error' => 'Amount must be a positive number with up to 2 decimal places'], 422);
    }

    $parts = explode('.', $text, 2);
    $whole = (int)$parts[0];
    $fraction = isset($parts[1]) ? (int)str_pad($parts[1], 2, '0') : 0;
    return [
        'value' => $whole . '.' . str_pad((string)$fraction, 2, '0', STR_PAD_LEFT),
        'cents' => ($whole * 100) + $fraction,
    ];
}

function database_amount_cents(string $value): int {
    $parts = explode('.', $value, 2);
    return ((int)$parts[0] * 100) + (isset($parts[1]) ? (int)str_pad($parts[1], 2, '0') : 0);
}

function fund_totals(): array {
    $pdo = db();
    $stmt = $pdo->query(
        "SELECT
            (SELECT COALESCE(SUM(amount), 0.00) FROM replenishments) AS fund,
            (SELECT COALESCE(SUM(amount), 0.00) FROM vouchers WHERE status <> 'rejected') AS spent"
    );
    $totals = $stmt->fetch();
    $fund = (string)$totals['fund'];
    $spent = (string)$totals['spent'];
    $fundCents = database_amount_cents($fund);
    $spentCents = database_amount_cents($spent);
    $balanceCents = $fundCents - $spentCents;

    return [
        'fund_cents' => $fundCents,
        'spent_cents' => $spentCents,
        'balance_cents' => $balanceCents,
        'fund' => number_format($fundCents / 100, 2, '.', ''),
        'spent' => number_format($spentCents / 100, 2, '.', ''),
        'balance' => number_format($balanceCents / 100, 2, '.', ''),
        'low_balance' => $fundCents > 0 && $balanceCents * 5 < $fundCents,
    ];
}

function lock_fund(): void {
    db()->query('SELECT id FROM users ORDER BY id FOR UPDATE')->fetchAll();
}

function lock_fund_and_get_totals(): array {
    lock_fund();
    return fund_totals();
}

function page_options(): array {
    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
    $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
    $page = ($page && $page > 0) ? $page : 1;
    $limit = ($limit && $limit > 0) ? min($limit, 100) : 20;
    $query = $_GET['q'] ?? '';
    if (!is_string($query)) json_out(['error' => 'Search text must be text'], 422);
    $query = trim($query);
    if (mb_strlen($query) > 100) json_out(['error' => 'Search text must be 100 characters or fewer'], 422);
    return [$page, $limit, $query, ($page - 1) * $limit];
}

function date_value($value): string {
    if (!is_string($value)) json_out(['error' => 'Date must use YYYY-MM-DD format'], 422);
    $text = trim((string)$value);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);
    if (!$date || $date->format('Y-m-d') !== $text) {
        json_out(['error' => 'Date must use YYYY-MM-DD format'], 422);
    }
    return $text;
}

function is_database_conflict(PDOException $error): bool {
    return (string)$error->getCode() === '23000';
}

function method_not_allowed(array $methods): void {
    header('Allow: ' . implode(', ', $methods));
    json_out(['error' => 'Method not allowed'], 405);
}
