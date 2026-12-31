<?php
require_once dirname(__DIR__) . '/lib/config.php';
require_once dirname(__DIR__) . '/lib/db.php';
require_once dirname(__DIR__) . '/lib/market_data.php';
require_once dirname(__DIR__) . '/lib/protective_exits.php';

$pdo = pt_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = pt_read_json_body();
    $action = isset($body['action']) ? (string)$body['action'] : '';

    if ($action === 'reset') {
        $startingCash = isset($body['starting_cash']) ? (float)$body['starting_cash'] : 100000.0;
        if ($startingCash < 1000.0 || $startingCash > 100000000.0) {
            pt_json_response(array('ok' => false, 'error' => 'Starting cash must be between $1,000 and $100,000,000'), 400);
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $pdo->beginTransaction();
        $pdo->exec("DELETE FROM positions");
        $pdo->exec("DELETE FROM orders");
        $pdo->exec("DELETE FROM equity_snapshots");
        $stmt = $pdo->prepare("UPDATE accounts SET starting_cash = ?, cash = ?, realized_pnl = 0.0, updated_at = ? WHERE id = 1");
        $stmt->execute(array($startingCash, $startingCash, $now));
        $snap = $pdo->prepare("INSERT INTO equity_snapshots (recorded_at, cash, market_value, equity) VALUES (?, ?, 0.0, ?)");
        $snap->execute(array($now, $startingCash, $startingCash));
        $pdo->commit();
        pt_json_response(array('ok' => true, 'message' => 'Paper account reset to $' . number_format($startingCash, 2)));
    }

    if ($action === 'settings') {
        $comm = isset($body['commission_per_trade']) ? max(0.0, min(100.0, (float)$body['commission_per_trade'])) : 0.0;
        $slip = isset($body['slippage_bps']) ? max(0.0, min(200.0, (float)$body['slippage_bps'])) : 5.0;
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $pdo->prepare("UPDATE accounts SET commission_per_trade = ?, slippage_bps = ?, updated_at = ? WHERE id = 1");
        $stmt->execute(array($comm, $slip, $now));
        pt_json_response(array('ok' => true, 'commission_per_trade' => $comm, 'slippage_bps' => $slip));
    }

    pt_json_response(array('ok' => false, 'error' => 'Unknown action'), 400);
}

// GET full account state
$acct = $pdo->query("SELECT * FROM accounts WHERE id = 1")->fetch();
$posRows = $pdo->query("
    SELECT p.*, t.title AS thesis_title
    FROM positions p
    LEFT JOIN theses t ON t.id = p.thesis_id
    WHERE p.qty > 0.000001
    ORDER BY p.symbol ASC
")->fetchAll();

$refresh = isset($_GET['refresh']) && $_GET['refresh'] === '1';
$positions = array();
$totalMarketValue = 0.0;
$totalCostBasis = 0.0;
$anySample = false;
$triggeredExits = array();

foreach ($posRows as $p) {
    $q = pt_fetch_quote($p['symbol'], $refresh);
    $exit = pt_process_protective_exit($pdo, $p, $q);
    if ($exit !== null) {
        $triggeredExits[] = $exit;
        continue;
    }
    $livePrice = $q['ok'] ? (float)$q['price'] : (float)$p['avg_cost'];
    if (isset($q['is_sample']) && $q['is_sample']) {
        $anySample = true;
    }
    $qty = (float)$p['qty'];
    $avgCost = (float)$p['avg_cost'];
    $mktVal = $qty * $livePrice;
    $costBasis = $qty * $avgCost;
    $unrealized = $mktVal - $costBasis;
    $unrealizedPct = $costBasis > 0 ? ($unrealized / $costBasis) * 100.0 : 0.0;

    $totalMarketValue += $mktVal;
    $totalCostBasis += $costBasis;

    $positions[] = array(
        'symbol' => $p['symbol'],
        'qty' => round($qty, 4),
        'exact_qty' => $qty,
        'avg_cost' => round($avgCost, 2),
        'price' => round($livePrice, 2),
        'day_change_pct' => isset($q['change_pct']) ? (float)$q['change_pct'] : 0.0,
        'market_value' => round($mktVal, 2),
        'cost_basis' => round($costBasis, 2),
        'unrealized_pnl' => round($unrealized, 2),
        'unrealized_pnl_pct' => round($unrealizedPct, 2),
        'stop_loss' => $p['stop_loss'] !== null ? (float)$p['stop_loss'] : null,
        'take_profit' => $p['take_profit'] !== null ? (float)$p['take_profit'] : null,
        'thesis_id' => $p['thesis_id'] !== null ? (int)$p['thesis_id'] : null,
        'thesis_title' => $p['thesis_title'] ? $p['thesis_title'] : '',
        'stage' => $p['stage'],
        'source' => isset($q['source']) ? $q['source'] : '',
        'is_sample' => isset($q['is_sample']) ? (bool)$q['is_sample'] : false,
    );
}

if ($triggeredExits) {
    $acct = $pdo->query("SELECT * FROM accounts WHERE id = 1")->fetch();
}
$cash = (float)$acct['cash'];
$startingCash = (float)$acct['starting_cash'];
$equity = $cash + $totalMarketValue;
$totalPnl = $equity - $startingCash;
$totalPnlPct = $startingCash > 0 ? ($totalPnl / $startingCash) * 100.0 : 0.0;
$unrealizedTotal = $totalMarketValue - $totalCostBasis;

pt_record_equity_snapshot($pdo, $cash, $totalMarketValue);

$pendingOrders = $pdo->query("
    SELECT o.*, t.title AS thesis_title
    FROM orders o
    LEFT JOIN theses t ON t.id = o.thesis_id
    WHERE o.status = 'pending'
    ORDER BY o.id DESC
")->fetchAll();

$recentOrders = $pdo->query("
    SELECT o.*, t.title AS thesis_title
    FROM orders o
    LEFT JOIN theses t ON t.id = o.thesis_id
    ORDER BY o.id DESC
    LIMIT 60
")->fetchAll();

$snapshots = $pdo->query("
    SELECT recorded_at, cash, market_value, equity
    FROM equity_snapshots
    ORDER BY id DESC
    LIMIT 80
")->fetchAll();
$snapshots = array_reverse($snapshots);

pt_json_response(array(
    'ok' => true,
    'account' => array(
        'name' => $acct['name'],
        'starting_cash' => round($startingCash, 2),
        'cash' => round($cash, 2),
        'market_value' => round($totalMarketValue, 2),
        'equity' => round($equity, 2),
        'unrealized_pnl' => round($unrealizedTotal, 2),
        'realized_pnl' => round((float)$acct['realized_pnl'], 2),
        'total_pnl' => round($totalPnl, 2),
        'total_pnl_pct' => round($totalPnlPct, 2),
        'commission_per_trade' => (float)$acct['commission_per_trade'],
        'slippage_bps' => (float)$acct['slippage_bps'],
        'any_sample_data' => $anySample,
    ),
    'positions' => $positions,
    'pending_orders' => $pendingOrders,
    'orders' => $recentOrders,
    'equity_snapshots' => $snapshots,
    'triggered_exits' => $triggeredExits,
));
