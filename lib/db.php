<?php
/**
 * SQLite persistence layer (PDO SQLite, PHP 7.4 compatible).
 */

require_once __DIR__ . '/config.php';

function pt_ensure_dirs() {
    if (!is_dir(PT_DATA_DIR)) {
        @mkdir(PT_DATA_DIR, 0775, true);
    }
    if (!is_dir(PT_CACHE_DIR)) {
        @mkdir(PT_CACHE_DIR, 0775, true);
    }
}

function pt_db() {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    pt_ensure_dirs();

    $pdo = new PDO('sqlite:' . PT_DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA foreign_keys = ON;');

    pt_init_schema($pdo);
    return $pdo;
}

function pt_init_schema(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS accounts (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            name TEXT NOT NULL DEFAULT 'Main Paper Account',
            starting_cash REAL NOT NULL DEFAULT 100000.0,
            cash REAL NOT NULL DEFAULT 100000.0,
            realized_pnl REAL NOT NULL DEFAULT 0.0,
            commission_per_trade REAL NOT NULL DEFAULT 0.0,
            slippage_bps REAL NOT NULL DEFAULT 5.0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS theses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            symbol TEXT NOT NULL,
            title TEXT NOT NULL,
            hypothesis TEXT NOT NULL DEFAULT '',
            entry_criteria TEXT NOT NULL DEFAULT '',
            invalidation TEXT NOT NULL DEFAULT '',
            conviction INTEGER NOT NULL DEFAULT 3,
            stage TEXT NOT NULL DEFAULT 'paper',
            status TEXT NOT NULL DEFAULT 'active',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS positions (
            symbol TEXT PRIMARY KEY,
            qty REAL NOT NULL DEFAULT 0.0,
            avg_cost REAL NOT NULL DEFAULT 0.0,
            stop_loss REAL NULL,
            take_profit REAL NULL,
            thesis_id INTEGER NULL,
            stage TEXT NOT NULL DEFAULT 'paper',
            updated_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            symbol TEXT NOT NULL,
            side TEXT NOT NULL,
            order_type TEXT NOT NULL,
            qty REAL NOT NULL,
            limit_price REAL NULL,
            fill_price REAL NULL,
            stop_loss REAL NULL,
            take_profit REAL NULL,
            commission REAL NOT NULL DEFAULT 0.0,
            realized_pnl REAL NULL,
            status TEXT NOT NULL DEFAULT 'filled',
            thesis_id INTEGER NULL,
            stage TEXT NOT NULL DEFAULT 'paper',
            notes TEXT NOT NULL DEFAULT '',
            data_source TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            filled_at TEXT NULL
        );

        CREATE TABLE IF NOT EXISTS equity_snapshots (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            recorded_at TEXT NOT NULL,
            cash REAL NOT NULL,
            market_value REAL NOT NULL,
            equity REAL NOT NULL
        );

        CREATE TABLE IF NOT EXISTS backtest_runs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            symbol TEXT NOT NULL,
            strategy TEXT NOT NULL,
            params_json TEXT NOT NULL,
            start_date TEXT NOT NULL,
            end_date TEXT NOT NULL,
            initial_capital REAL NOT NULL,
            final_equity REAL NOT NULL,
            total_return_pct REAL NOT NULL,
            cagr_pct REAL NOT NULL,
            max_drawdown_pct REAL NOT NULL,
            sharpe REAL NOT NULL,
            win_rate_pct REAL NOT NULL,
            expected_value REAL NOT NULL,
            strategy_score INTEGER NOT NULL,
            trade_count INTEGER NOT NULL,
            data_source TEXT NOT NULL,
            summary_json TEXT NOT NULL,
            created_at TEXT NOT NULL
        );
    ");

    $row = $pdo->query("SELECT id FROM accounts WHERE id = 1")->fetch();
    if (!$row) {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $pdo->prepare("
            INSERT INTO accounts (id, name, starting_cash, cash, realized_pnl, commission_per_trade, slippage_bps, created_at, updated_at)
            VALUES (1, 'Main Paper Account', 100000.0, 100000.0, 0.0, 0.0, 5.0, ?, ?)
        ");
        $stmt->execute(array($now, $now));

        $snap = $pdo->prepare("INSERT INTO equity_snapshots (recorded_at, cash, market_value, equity) VALUES (?, 100000.0, 0.0, 100000.0)");
        $snap->execute(array($now));
    }
}

function pt_record_equity_snapshot(PDO $pdo, $cash, $marketValue) {
    $equity = round($cash + $marketValue, 2);
    $last = $pdo->query("SELECT equity, recorded_at FROM equity_snapshots ORDER BY id DESC LIMIT 1")->fetch();
    $now = gmdate('Y-m-d\TH:i:s\Z');
    // Avoid spamming duplicate snapshots within the same minute if equity unchanged
    if ($last && abs((float)$last['equity'] - $equity) < 0.01 && substr($last['recorded_at'], 0, 16) === substr($now, 0, 16)) {
        return;
    }
    $stmt = $pdo->prepare("INSERT INTO equity_snapshots (recorded_at, cash, market_value, equity) VALUES (?, ?, ?, ?)");
    $stmt->execute(array($now, round($cash, 2), round($marketValue, 2), $equity));
}
