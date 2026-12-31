<?php
require_once dirname(__DIR__) . '/lib/config.php';
require_once dirname(__DIR__) . '/lib/db.php';

$pdo = pt_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $rows = $pdo->query("
        SELECT t.*,
            (SELECT COUNT(*) FROM orders o WHERE o.thesis_id = t.id AND o.status = 'filled') AS trade_count,
            (SELECT COALESCE(SUM(o.realized_pnl), 0) FROM orders o WHERE o.thesis_id = t.id AND o.realized_pnl IS NOT NULL) AS realized_pnl
        FROM theses t
        ORDER BY t.id DESC
    ")->fetchAll();
    pt_json_response(array('ok' => true, 'theses' => $rows));
}

if ($method === 'POST') {
    $body = pt_read_json_body();
    $action = isset($body['action']) ? (string)$body['action'] : 'create';
    $now = gmdate('Y-m-d\TH:i:s\Z');

    if ($action === 'delete') {
        $id = isset($body['id']) ? (int)$body['id'] : 0;
        $stmt = $pdo->prepare("DELETE FROM theses WHERE id = ?");
        $stmt->execute(array($id));
        pt_json_response(array('ok' => true, 'deleted' => $stmt->rowCount()));
    }

    if ($action === 'update_stage') {
        $id = isset($body['id']) ? (int)$body['id'] : 0;
        $stage = isset($body['stage']) ? trim((string)$body['stage']) : 'paper';
        if (!in_array($stage, array('paper', 'small_live', 'scaled_live', 'retired'), true)) {
            pt_json_response(array('ok' => false, 'error' => 'Invalid stage'), 400);
        }
        $stmt = $pdo->prepare("UPDATE theses SET stage = ?, updated_at = ? WHERE id = ?");
        $stmt->execute(array($stage, $now, $id));
        pt_json_response(array('ok' => true, 'id' => $id, 'stage' => $stage));
    }

    $symbol = isset($body['symbol']) ? pt_sanitize_symbol($body['symbol']) : '';
    $title = isset($body['title']) ? trim((string)$body['title']) : '';
    $hypothesis = isset($body['hypothesis']) ? trim((string)$body['hypothesis']) : '';
    $entryCriteria = isset($body['entry_criteria']) ? trim((string)$body['entry_criteria']) : '';
    $invalidation = isset($body['invalidation']) ? trim((string)$body['invalidation']) : '';
    $conviction = isset($body['conviction']) ? max(1, min(5, (int)$body['conviction'])) : 3;
    $stage = isset($body['stage']) ? trim((string)$body['stage']) : 'paper';
    if (!in_array($stage, array('paper', 'small_live', 'scaled_live', 'retired'), true)) {
        $stage = 'paper';
    }

    if ($symbol === '' || $title === '') {
        pt_json_response(array('ok' => false, 'error' => 'Symbol and thesis title are required'), 400);
    }

    $stmt = $pdo->prepare("
        INSERT INTO theses (symbol, title, hypothesis, entry_criteria, invalidation, conviction, stage, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)
    ");
    $stmt->execute(array($symbol, $title, $hypothesis, $entryCriteria, $invalidation, $conviction, $stage, $now, $now));
    pt_json_response(array('ok' => true, 'id' => (int)$pdo->lastInsertId()));
}

pt_json_response(array('ok' => false, 'error' => 'Method not allowed'), 405);
