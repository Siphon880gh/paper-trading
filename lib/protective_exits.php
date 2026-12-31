<?php
/**
 * Automatic paper-position exits for stop-loss and take-profit levels.
 * Checked when the account is loaded or pending limit orders are checked.
 */

function pt_process_protective_exit(PDO $pdo, array $position, array $quote) {
    if ($position['stop_loss'] === null && $position['take_profit'] === null) {
        return null;
    }
    if (empty($quote['ok']) || !isset($quote['price']) || (float)$quote['price'] <= 0) {
        return null;
    }

    $price = (float)$quote['price'];
    $trigger = function ($p) use ($price) {
        if ($p['stop_loss'] !== null && (float)$p['stop_loss'] > 0 && $price <= (float)$p['stop_loss']) {
            return 'Stop-loss';
        }
        if ($p['take_profit'] !== null && (float)$p['take_profit'] > 0 && $price >= (float)$p['take_profit']) {
            return 'Take-profit';
        }
        return null;
    };
    if ($trigger($position) === null) {
        return null;
    }

    // Do not automatically close a real-data position using offline sample prices.
    if (!empty($quote['is_sample'])) {
        $last = $pdo->prepare("SELECT data_source FROM orders WHERE symbol = ? AND side = 'buy' AND status = 'filled' ORDER BY id DESC LIMIT 1");
        $last->execute(array($position['symbol']));
        $source = $last->fetchColumn();
        if ($source === false || strpos((string)$source, 'SAMPLE') !== 0) {
            return null;
        }
    }

    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $st = $pdo->prepare("SELECT * FROM positions WHERE symbol = ?");
        $st->execute(array($position['symbol']));
        $p = $st->fetch();
        $reason = $p ? $trigger($p) : null;
        if ($reason === null || (float)$p['qty'] <= 0) {
            $pdo->exec('ROLLBACK');
            return null;
        }

        $acct = $pdo->query("SELECT * FROM accounts WHERE id = 1")->fetch();
        $qty = (float)$p['qty'];
        $fillPrice = round($price * (1.0 - (float)$acct['slippage_bps'] / 10000.0), 2);
        $commission = (float)$acct['commission_per_trade'];
        $proceeds = ($qty * $fillPrice) - $commission;
        $realized = round($proceeds - ($qty * (float)$p['avg_cost']), 2);
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $level = $reason === 'Stop-loss' ? (float)$p['stop_loss'] : (float)$p['take_profit'];
        $note = $reason . ' triggered at $' . number_format($level, 2);
        $dataSource = isset($quote['source']) ? (string)$quote['source'] : '';

        $upd = $pdo->prepare("UPDATE accounts SET cash = cash + ?, realized_pnl = realized_pnl + ?, updated_at = ? WHERE id = 1");
        $upd->execute(array($proceeds, $realized, $now));
        $del = $pdo->prepare("DELETE FROM positions WHERE symbol = ?");
        $del->execute(array($p['symbol']));

        // Remaining sell orders for this closed position would otherwise stay pending.
        $cancel = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE symbol = ? AND side = 'sell' AND status = 'pending'");
        $cancel->execute(array($p['symbol']));

        $ins = $pdo->prepare("
            INSERT INTO orders (symbol, side, order_type, qty, limit_price, fill_price, stop_loss, take_profit, commission, realized_pnl, status, thesis_id, stage, notes, data_source, created_at, filled_at)
            VALUES (?, 'sell', 'market', ?, NULL, ?, ?, ?, ?, ?, 'filled', ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute(array(
            $p['symbol'], $qty, $fillPrice, $p['stop_loss'], $p['take_profit'],
            round($commission, 2), $realized, $p['thesis_id'], $p['stage'], $note, $dataSource, $now, $now
        ));
        $orderId = (int)$pdo->lastInsertId();
        $pdo->exec('COMMIT');

        return array(
            'order_id' => $orderId,
            'symbol' => $p['symbol'],
            'reason' => $reason,
            'qty' => $qty,
            'fill_price' => $fillPrice,
            'realized_pnl' => $realized,
        );
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}
