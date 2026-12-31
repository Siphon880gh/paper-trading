<?php
require_once dirname(__DIR__) . '/lib/config.php';
require_once dirname(__DIR__) . '/lib/db.php';
require_once dirname(__DIR__) . '/lib/market_data.php';
require_once dirname(__DIR__) . '/lib/backtester.php';

$pdo = pt_db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_GET['id'])) {
        $stmt = $pdo->prepare("SELECT * FROM backtest_runs WHERE id = ?");
        $stmt->execute(array((int)$_GET['id']));
        $row = $stmt->fetch();
        if (!$row) {
            pt_json_response(array('ok' => false, 'error' => 'Run not found'), 404);
        }
        $row['params'] = json_decode($row['params_json'], true);
        $row['summary'] = json_decode($row['summary_json'], true);
        unset($row['params_json'], $row['summary_json']);
        pt_json_response(array('ok' => true, 'run' => $row));
    }

    $runs = $pdo->query("
        SELECT id, symbol, strategy, params_json, start_date, end_date, initial_capital, final_equity,
               total_return_pct, cagr_pct, max_drawdown_pct, sharpe, win_rate_pct, expected_value,
               strategy_score, trade_count, data_source, created_at
        FROM backtest_runs
        ORDER BY id DESC
        LIMIT 30
    ")->fetchAll();
    foreach ($runs as &$r) {
        $r['params'] = json_decode($r['params_json'], true);
        unset($r['params_json']);
    }
    pt_json_response(array('ok' => true, 'runs' => $runs));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = pt_read_json_body();
    if (isset($body['action']) && $body['action'] === 'delete') {
        $id = isset($body['id']) ? (int)$body['id'] : 0;
        $stmt = $pdo->prepare("DELETE FROM backtest_runs WHERE id = ?");
        $stmt->execute(array($id));
        pt_json_response(array('ok' => true, 'deleted' => $stmt->rowCount()));
    }

    $symbol = isset($body['symbol']) ? pt_sanitize_symbol($body['symbol']) : 'AAPL';
    $strategy = isset($body['strategy']) ? trim((string)$body['strategy']) : 'sma_crossover';
    $allowedStrategies = array('sma_crossover', 'rsi_reversion', 'macd_momentum', 'bollinger_breakout', 'buy_and_hold');
    if (!in_array($strategy, $allowedStrategies, true)) {
        pt_json_response(array('ok' => false, 'error' => 'Invalid strategy'), 400);
    }

    $range = isset($body['range']) ? trim((string)$body['range']) : '5y';
    $startDate = isset($body['start_date']) ? trim((string)$body['start_date']) : '';
    $endDate = isset($body['end_date']) ? trim((string)$body['end_date']) : '';
    $saveRun = !isset($body['save']) || (bool)$body['save'];

    $hist = pt_fetch_history($symbol, $range, $startDate, $endDate, false);
    if (!$hist['ok']) {
        pt_json_response(array('ok' => false, 'error' => isset($hist['error']) ? $hist['error'] : 'Failed to fetch history'), 400);
    }

    $bt = pt_run_backtest($hist['bars'], array(
        'strategy' => $strategy,
        'initial_capital' => isset($body['initial_capital']) ? (float)$body['initial_capital'] : 100000.0,
        'commission' => isset($body['commission']) ? (float)$body['commission'] : 0.0,
        'slippage_bps' => isset($body['slippage_bps']) ? (float)$body['slippage_bps'] : 5.0,
        'stop_loss_pct' => isset($body['stop_loss_pct']) ? (float)$body['stop_loss_pct'] : 0.0,
        'take_profit_pct' => isset($body['take_profit_pct']) ? (float)$body['take_profit_pct'] : 0.0,
        'params' => isset($body['params']) && is_array($body['params']) ? $body['params'] : array(),
    ));

    if (!$bt['ok']) {
        pt_json_response($bt, 400);
    }

    $bt['symbol'] = $symbol;
    $bt['strategy'] = $strategy;
    $bt['source'] = $hist['source'];
    $bt['is_sample'] = $hist['is_sample'];
    $bt['cached'] = isset($hist['cached']) ? (bool)$hist['cached'] : false;

    $runId = null;
    if ($saveRun) {
        $m = $bt['metrics'];
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $pdo->prepare("
            INSERT INTO backtest_runs (
                symbol, strategy, params_json, start_date, end_date, initial_capital, final_equity,
                total_return_pct, cagr_pct, max_drawdown_pct, sharpe, win_rate_pct, expected_value,
                strategy_score, trade_count, data_source, summary_json, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $summaryPayload = array(
            'metrics' => $m,
            'yearly' => $bt['yearly'],
            'monte_carlo' => $bt['monte_carlo'],
        );
        $stmt->execute(array(
            $symbol,
            $strategy,
            json_encode(isset($body['params']) ? $body['params'] : array()),
            $bt['start_date'],
            $bt['end_date'],
            $m['initial_capital'],
            $m['final_equity'],
            $m['total_return_pct'],
            $m['cagr_pct'],
            $m['max_drawdown_pct'],
            $m['sharpe'],
            $m['win_rate_pct'],
            $m['expected_value'],
            $m['strategy_score'],
            $m['trade_count'],
            $hist['source'],
            json_encode($summaryPayload, JSON_UNESCAPED_SLASHES),
            $now,
        ));
        $runId = (int)$pdo->lastInsertId();
    }
    $bt['run_id'] = $runId;

    pt_json_response($bt);
}

pt_json_response(array('ok' => false, 'error' => 'Method not allowed'), 405);
