<?php
require_once dirname(__DIR__) . '/lib/config.php';
require_once dirname(__DIR__) . '/lib/db.php';
require_once dirname(__DIR__) . '/lib/market_data.php';
require_once dirname(__DIR__) . '/lib/protective_exits.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pt_json_response(array('ok' => false, 'error' => 'POST required'), 405);
}

$pdo = pt_db();
$body = pt_read_json_body();
$action = isset($body['action']) ? (string)$body['action'] : 'place';

function pt_execute_fill(PDO $pdo, $acct, $params, $fillPrice, $dataSource) {
    $symbol = $params['symbol'];
    $side = $params['side'];
    $qty = (float)$params['qty'];
    $commission = (float)$acct['commission_per_trade'];
    $now = gmdate('Y-m-d\TH:i:s\Z');
    $cash = (float)$acct['cash'];
    $realizedTotal = (float)$acct['realized_pnl'];

    $posStmt = $pdo->prepare("SELECT * FROM positions WHERE symbol = ?");
    $posStmt->execute(array($symbol));
    $pos = $posStmt->fetch();

    $orderRealizedPnl = null;

    if ($side === 'buy') {
        $totalCost = ($qty * $fillPrice) + $commission;
        if ($totalCost > $cash + 0.01) {
            return array('ok' => false, 'error' => 'Insufficient paper buying power. Need $' . number_format($totalCost, 2) . ', have $' . number_format($cash, 2));
        }
        $newCash = $cash - $totalCost;

        if ($pos) {
            $oldQty = (float)$pos['qty'];
            $oldAvg = (float)$pos['avg_cost'];
            $newQty = $oldQty + $qty;
            $newAvg = (($oldQty * $oldAvg) + ($qty * $fillPrice)) / $newQty;
            $upd = $pdo->prepare("
                UPDATE positions
                SET qty = ?, avg_cost = ?, stop_loss = COALESCE(?, stop_loss), take_profit = COALESCE(?, take_profit),
                    thesis_id = COALESCE(?, thesis_id), stage = ?, updated_at = ?
                WHERE symbol = ?
            ");
            $upd->execute(array($newQty, $newAvg, $params['stop_loss'], $params['take_profit'], $params['thesis_id'], $params['stage'], $now, $symbol));
        } else {
            $ins = $pdo->prepare("
                INSERT INTO positions (symbol, qty, avg_cost, stop_loss, take_profit, thesis_id, stage, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute(array($symbol, $qty, $fillPrice, $params['stop_loss'], $params['take_profit'], $params['thesis_id'], $params['stage'], $now));
        }

        $updAcct = $pdo->prepare("UPDATE accounts SET cash = ?, updated_at = ? WHERE id = 1");
        $updAcct->execute(array($newCash, $now));
    } else {
        // SELL
        if (!$pos || (float)$pos['qty'] + 0.000001 < $qty) {
            $owned = $pos ? (float)$pos['qty'] : 0.0;
            return array('ok' => false, 'error' => 'Insufficient shares of ' . $symbol . '. Trying to sell ' . $qty . ', own ' . round($owned, 4));
        }
        $oldQty = (float)$pos['qty'];
        $avgCost = (float)$pos['avg_cost'];
        $proceeds = ($qty * $fillPrice) - $commission;
        $orderRealizedPnl = round($proceeds - ($qty * $avgCost), 2);
        $newCash = $cash + $proceeds;
        $newRealized = $realizedTotal + $orderRealizedPnl;
        $remQty = $oldQty - $qty;

        if ($remQty <= 0.00001) {
            $del = $pdo->prepare("DELETE FROM positions WHERE symbol = ?");
            $del->execute(array($symbol));
        } else {
            $upd = $pdo->prepare("UPDATE positions SET qty = ?, updated_at = ? WHERE symbol = ?");
            $upd->execute(array($remQty, $now, $symbol));
        }

        $updAcct = $pdo->prepare("UPDATE accounts SET cash = ?, realized_pnl = ?, updated_at = ? WHERE id = 1");
        $updAcct->execute(array($newCash, $newRealized, $now));
    }

    return array(
        'ok' => true,
        'fill_price' => round($fillPrice, 2),
        'commission' => round($commission, 2),
        'realized_pnl' => $orderRealizedPnl,
        'filled_at' => $now,
        'data_source' => $dataSource,
    );
}

// Cancel a pending limit order
if ($action === 'cancel') {
    $oid = isset($body['order_id']) ? (int)$body['order_id'] : 0;
    if ($oid <= 0) {
        pt_json_response(array('ok' => false, 'error' => 'Invalid order_id'), 400);
    }
    $stmt = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ? AND status = 'pending'");
    $stmt->execute(array($oid));
    pt_json_response(array('ok' => true, 'cancelled' => $stmt->rowCount()));
}

// Check and fill any marketable pending limit orders
if ($action === 'check_limits') {
    $pending = $pdo->query("SELECT * FROM orders WHERE status = 'pending' ORDER BY id ASC")->fetchAll();
    $filledIds = array();
    $errors = array();

    foreach ($pending as $o) {
        $q = pt_fetch_quote($o['symbol'], true);
        if (!$q['ok']) continue;
        $price = (float)$q['price'];
        $lim = (float)$o['limit_price'];
        $canFill = ($o['side'] === 'buy' && $price <= $lim) || ($o['side'] === 'sell' && $price >= $lim);
        if (!$canFill) continue;

        $acct = $pdo->query("SELECT * FROM accounts WHERE id = 1")->fetch();
        $pdo->beginTransaction();
        $res = pt_execute_fill($pdo, $acct, array(
            'symbol' => $o['symbol'],
            'side' => $o['side'],
            'qty' => (float)$o['qty'],
            'stop_loss' => $o['stop_loss'],
            'take_profit' => $o['take_profit'],
            'thesis_id' => $o['thesis_id'],
            'stage' => $o['stage'],
        ), $price, $q['source']);

        if ($res['ok']) {
            $upd = $pdo->prepare("UPDATE orders SET status = 'filled', fill_price = ?, commission = ?, realized_pnl = ?, data_source = ?, filled_at = ? WHERE id = ?");
            $upd->execute(array($res['fill_price'], $res['commission'], $res['realized_pnl'], $res['data_source'], $res['filled_at'], $o['id']));
            $pdo->commit();
            $filledIds[] = (int)$o['id'];
        } else {
            $pdo->rollBack();
            $errors[] = 'Order #' . $o['id'] . ': ' . $res['error'];
        }
    }

    $protective = $pdo->query("SELECT * FROM positions WHERE qty > 0 AND (stop_loss IS NOT NULL OR take_profit IS NOT NULL)")->fetchAll();
    foreach ($protective as $protectedPosition) {
        $q = pt_fetch_quote($protectedPosition['symbol'], true);
        $exit = pt_process_protective_exit($pdo, $protectedPosition, $q);
        if ($exit !== null) {
            $filledIds[] = $exit['order_id'];
        }
    }

    pt_json_response(array('ok' => true, 'filled_count' => count($filledIds), 'filled_ids' => $filledIds, 'errors' => $errors));
}

// Place a new order
$symbol = isset($body['symbol']) ? pt_sanitize_symbol($body['symbol']) : '';
$side = isset($body['side']) ? strtolower(trim((string)$body['side'])) : 'buy';
$orderType = isset($body['order_type']) ? strtolower(trim((string)$body['order_type'])) : 'market';
$qty = isset($body['qty']) ? (float)$body['qty'] : 0.0;
$notional = isset($body['notional']) ? (float)$body['notional'] : 0.0;
$limitPrice = (isset($body['limit_price']) && $body['limit_price'] !== '' && $body['limit_price'] !== null) ? (float)$body['limit_price'] : null;
$stopLoss = (isset($body['stop_loss']) && $body['stop_loss'] !== '' && $body['stop_loss'] !== null) ? (float)$body['stop_loss'] : null;
$takeProfit = (isset($body['take_profit']) && $body['take_profit'] !== '' && $body['take_profit'] !== null) ? (float)$body['take_profit'] : null;
$thesisId = (isset($body['thesis_id']) && (int)$body['thesis_id'] > 0) ? (int)$body['thesis_id'] : null;
$stage = isset($body['stage']) ? trim((string)$body['stage']) : 'paper';
if (!in_array($stage, array('paper', 'small_live', 'scaled_live'), true)) {
    $stage = 'paper';
}
$notes = isset($body['notes']) ? trim((string)$body['notes']) : '';

if ($symbol === '') {
    pt_json_response(array('ok' => false, 'error' => 'Symbol is required'), 400);
}
if (!in_array($side, array('buy', 'sell'), true)) {
    pt_json_response(array('ok' => false, 'error' => 'Side must be buy or sell'), 400);
}
if (!in_array($orderType, array('market', 'limit'), true)) {
    pt_json_response(array('ok' => false, 'error' => 'Order type must be market or limit'), 400);
}
if ($orderType === 'limit' && ($limitPrice === null || $limitPrice <= 0)) {
    pt_json_response(array('ok' => false, 'error' => 'Limit order requires a positive limit price'), 400);
}

$q = pt_fetch_quote($symbol, false);
if (!$q['ok']) {
    pt_json_response(array('ok' => false, 'error' => 'Could not fetch quote for ' . $symbol), 400);
}
$quotePrice = (float)$q['price'];

if ($qty <= 0 && $notional > 0 && $quotePrice > 0) {
    $refPrice = ($orderType === 'limit' && $limitPrice > 0) ? $limitPrice : $quotePrice;
    $qty = round($notional / $refPrice, 4);
}
if ($qty <= 0) {
    pt_json_response(array('ok' => false, 'error' => 'Quantity or dollar notional must be greater than 0'), 400);
}

$acct = $pdo->query("SELECT * FROM accounts WHERE id = 1")->fetch();
$slipBps = (float)$acct['slippage_bps'];
$slipFactor = ($side === 'buy') ? (1.0 + $slipBps / 10000.0) : (1.0 - $slipBps / 10000.0);
$now = gmdate('Y-m-d\TH:i:s\Z');

$shouldFillNow = ($orderType === 'market') ||
    ($orderType === 'limit' && $side === 'buy' && $quotePrice <= $limitPrice) ||
    ($orderType === 'limit' && $side === 'sell' && $quotePrice >= $limitPrice);

if ($shouldFillNow) {
    $execPrice = ($orderType === 'market') ? round($quotePrice * $slipFactor, 2) : round($quotePrice, 2);
    $pdo->beginTransaction();
    $res = pt_execute_fill($pdo, $acct, array(
        'symbol' => $symbol,
        'side' => $side,
        'qty' => $qty,
        'stop_loss' => $stopLoss,
        'take_profit' => $takeProfit,
        'thesis_id' => $thesisId,
        'stage' => $stage,
    ), $execPrice, $q['source']);

    if (!$res['ok']) {
        $pdo->rollBack();
        pt_json_response($res, 400);
    }

    $ins = $pdo->prepare("
        INSERT INTO orders (symbol, side, order_type, qty, limit_price, fill_price, stop_loss, take_profit, commission, realized_pnl, status, thesis_id, stage, notes, data_source, created_at, filled_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'filled', ?, ?, ?, ?, ?, ?)
    ");
    $ins->execute(array(
        $symbol, $side, $orderType, $qty, $limitPrice, $res['fill_price'], $stopLoss, $takeProfit,
        $res['commission'], $res['realized_pnl'], $thesisId, $stage, $notes, $q['source'], $now, $res['filled_at']
    ));
    $orderId = (int)$pdo->lastInsertId();
    $pdo->commit();

    pt_json_response(array(
        'ok' => true,
        'status' => 'filled',
        'order_id' => $orderId,
        'symbol' => $symbol,
        'side' => $side,
        'qty' => $qty,
        'fill_price' => $res['fill_price'],
        'realized_pnl' => $res['realized_pnl'],
        'source' => $q['source'],
        'is_sample' => $q['is_sample'],
    ));
} else {
    // Queue pending limit order
    $ins = $pdo->prepare("
        INSERT INTO orders (symbol, side, order_type, qty, limit_price, fill_price, stop_loss, take_profit, commission, realized_pnl, status, thesis_id, stage, notes, data_source, created_at, filled_at)
        VALUES (?, ?, 'limit', ?, ?, NULL, ?, ?, 0.0, NULL, 'pending', ?, ?, ?, ?, ?, NULL)
    ");
    $ins->execute(array(
        $symbol, $side, $qty, $limitPrice, $stopLoss, $takeProfit, $thesisId, $stage, $notes, $q['source'], $now
    ));
    $orderId = (int)$pdo->lastInsertId();

    pt_json_response(array(
        'ok' => true,
        'status' => 'pending',
        'order_id' => $orderId,
        'symbol' => $symbol,
        'side' => $side,
        'qty' => $qty,
        'limit_price' => $limitPrice,
        'current_price' => $quotePrice,
        'source' => $q['source'],
    ));
}
