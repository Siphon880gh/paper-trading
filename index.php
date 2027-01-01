<?php
require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
// Ensure DB & directories initialize cleanly on first load
pt_db();
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#091011">
  <title>Paper Trading &amp; Backtesting · Stocks Hog</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
</head>
<body>
  <div class="shell">
    <header class="topbar">
      <div class="brand">
        <a href="../" class="back-link" title="Back to Stocks Hog">← Stocks Hog</a>
        <span class="mark" aria-hidden="true"><i></i><i></i><i></i></span>
        <div class="brand-copy">
          <span class="brand-name">Paper Trading &amp; Backtesting</span>
          <span class="brand-sub">Virtual execution · Strategy lab · Thesis graduation</span>
        </div>
      </div>
      <div class="topbar-right">
        <span id="global-source-pill" class="pill pill-muted">Checking data feed…</span>
        <button id="btn-refresh-all" class="btn btn-ghost btn-sm" type="button">↻ Refresh</button>
      </div>
    </header>

    <div id="sample-banner" class="banner banner-warn hidden">
      <strong>Sample Data Active:</strong> Live market providers were unavailable or rate-limited for one or more symbols. Prices shown with a <code>SAMPLE</code> badge are deterministic synthetic data for testing only.
    </div>

    <nav class="tabs" role="tablist">
      <button class="tab active" data-tab="paper" role="tab" aria-selected="true">Paper Trading Desk</button>
      <button class="tab" data-tab="backtest" role="tab" aria-selected="false">Backtesting Lab</button>
      <button class="tab" data-tab="thesis" role="tab" aria-selected="false">Thesis &amp; Graduation</button>
      <button class="tab" data-tab="setup" role="tab" aria-selected="false">Data &amp; API Status</button>
    </nav>

    <!-- ==================== TAB 1: PAPER TRADING DESK ==================== -->
    <section id="tab-paper" class="tab-panel active">
      <div class="kpi-grid" id="acct-kpis">
        <div class="kpi-card">
          <span class="kpi-label">Total Equity</span>
          <div class="kpi-value" id="kpi-equity">$100,000.00</div>
          <span class="kpi-sub" id="kpi-total-pnl">$0.00 (0.00%)</span>
        </div>
        <div class="kpi-card">
          <span class="kpi-label">Buying Power (Cash)</span>
          <div class="kpi-value" id="kpi-cash">$100,000.00</div>
          <span class="kpi-sub" id="kpi-starting">Start: $100,000.00</span>
        </div>
        <div class="kpi-card">
          <span class="kpi-label">Positions Market Value</span>
          <div class="kpi-value" id="kpi-mktval">$0.00</div>
          <span class="kpi-sub" id="kpi-pos-count">0 open positions</span>
        </div>
        <div class="kpi-card">
          <span class="kpi-label">Unrealized P&amp;L</span>
          <div class="kpi-value" id="kpi-unrealized">$0.00</div>
          <span class="kpi-sub">Open mark-to-market</span>
        </div>
        <div class="kpi-card">
          <span class="kpi-label">Realized P&amp;L</span>
          <div class="kpi-value" id="kpi-realized">$0.00</div>
          <span class="kpi-sub">Closed paper trades</span>
        </div>
      </div>

      <!-- Watchlist & Quote Bar -->
      <div class="card quote-bar">
        <div class="quote-search">
          <label class="sr-only" for="quote-symbol-input">Ticker symbol</label>
          <input id="quote-symbol-input" type="text" value="AAPL" maxlength="12" placeholder="Ticker (e.g. AAPL)">
          <button id="btn-fetch-quote" class="btn btn-primary btn-sm" type="button">Get Quote</button>
          <div class="chips" id="watchlist-chips">
            <button type="button" class="chip" data-sym="AAPL">AAPL</button>
            <button type="button" class="chip" data-sym="NVDA">NVDA</button>
            <button type="button" class="chip" data-sym="MSFT">MSFT</button>
            <button type="button" class="chip" data-sym="SPY">SPY</button>
            <button type="button" class="chip" data-sym="QQQ">QQQ</button>
            <button type="button" class="chip" data-sym="TSLA">TSLA</button>
            <button type="button" class="chip" data-sym="AMD">AMD</button>
            <button type="button" class="chip" data-sym="META">META</button>
          </div>
        </div>
        <div class="quote-readout" id="quote-readout">
          <div class="qr-main">
            <span class="qr-sym" id="qr-sym">AAPL</span>
            <span class="qr-price" id="qr-price">—</span>
            <span class="qr-chg" id="qr-chg">—</span>
          </div>
          <div class="qr-meta">
            <span id="qr-hl">H: — · L: —</span>
            <span id="qr-source" class="pill pill-muted">—</span>
            <button id="btn-quote-to-bt" class="btn btn-ghost btn-xs" type="button">Backtest →</button>
          </div>
        </div>
      </div>

      <div class="two-col">
        <!-- Order Ticket -->
        <div class="card">
          <div class="card-head">
            <h2>Paper Order Ticket</h2>
            <div class="seg-toggle" id="side-toggle">
              <button type="button" class="seg active buy" data-side="buy">BUY</button>
              <button type="button" class="seg sell" data-side="sell">SELL</button>
            </div>
          </div>
          <form id="order-form" class="form-grid">
            <div class="field">
              <label for="ord-symbol">Symbol</label>
              <input id="ord-symbol" name="symbol" type="text" value="AAPL" required>
            </div>
            <div class="field">
              <label for="ord-type">Order Type</label>
              <select id="ord-type" name="order_type">
                <option value="market">Market</option>
                <option value="limit">Limit</option>
              </select>
            </div>
            <div class="field hidden" id="field-limit-price">
              <label for="ord-limit">Limit Price ($)</label>
              <input id="ord-limit" name="limit_price" type="number" step="0.01" min="0.01" placeholder="e.g. 180.00">
            </div>
            <div class="field">
              <label for="ord-size-mode">Size By</label>
              <select id="ord-size-mode">
                <option value="qty">Shares</option>
                <option value="notional">Dollar Amount ($)</option>
              </select>
            </div>
            <div class="field" id="field-qty">
              <label for="ord-qty">Shares</label>
              <input id="ord-qty" name="qty" type="number" step="0.01" min="0.01" value="10">
            </div>
            <div class="field hidden" id="field-notional">
              <label for="ord-notional">Notional ($)</label>
              <input id="ord-notional" name="notional" type="number" step="10" min="1" value="2500">
            </div>
            <div class="field">
              <label for="ord-sl" title="Closes the position when the account refreshes or pending orders are checked, if the price is at or below this level">Stop-Loss ($ opt.)</label>
              <input id="ord-sl" name="stop_loss" type="number" step="0.01" min="0.01" placeholder="Optional">
            </div>
            <div class="field">
              <label for="ord-tp" title="Closes the position when the account refreshes or pending orders are checked, if the price is at or above this level">Take-Profit ($ opt.)</label>
              <input id="ord-tp" name="take_profit" type="number" step="0.01" min="0.01" placeholder="Optional">
            </div>
            <div class="field">
              <label for="ord-thesis">Link Thesis</label>
              <select id="ord-thesis" name="thesis_id">
                <option value="">— None —</option>
              </select>
            </div>
            <div class="field">
              <label for="ord-stage">Graduation Stage</label>
              <select id="ord-stage" name="stage">
                <option value="paper">Paper Validation</option>
                <option value="small_live">Small Live (Simulated)</option>
                <option value="scaled_live">Scaled Live (Simulated)</option>
              </select>
            </div>
            <div class="field full">
              <label for="ord-notes">Trade Note</label>
              <input id="ord-notes" name="notes" type="text" placeholder="Setup, catalyst, or rule check…">
            </div>
            <div class="order-summary full">
              <span id="ord-est-cost">Est. value: —</span>
              <button type="submit" id="btn-submit-order" class="btn btn-primary">Place Paper BUY</button>
            </div>
            <div id="order-feedback" class="feedback full hidden"></div>
          </form>
        </div>

        <!-- Account Equity Curve & Controls -->
        <div class="card">
          <div class="card-head">
            <h2>Account Equity Curve</h2>
            <div class="btn-row">
              <button id="btn-check-limits" class="btn btn-ghost btn-xs" type="button">Check Limit Fills</button>
              <button id="btn-toggle-reset" class="btn btn-danger-ghost btn-xs" type="button">Reset Account</button>
            </div>
          </div>
          <div class="chart-wrap chart-sm">
            <canvas id="acct-equity-chart"></canvas>
          </div>
          <div id="reset-panel" class="inline-panel hidden">
            <div class="form-row">
              <label for="reset-cash">Reset Cash ($):</label>
              <input id="reset-cash" type="number" value="100000" min="1000" step="1000">
              <button id="btn-confirm-reset" class="btn btn-danger btn-xs" type="button">Confirm Reset</button>
              <button id="btn-cancel-reset" class="btn btn-ghost btn-xs" type="button">Cancel</button>
            </div>
          </div>
          <div class="friction-bar">
            <span>Execution Friction:</span>
            <label>Comm ($) <input id="set-comm" type="number" step="0.5" min="0" value="0" class="mini-input"></label>
            <label>Slip (bps) <input id="set-slip" type="number" step="1" min="0" max="200" value="5" class="mini-input"></label>
            <button id="btn-save-friction" class="btn btn-ghost btn-xs" type="button">Save</button>
          </div>
        </div>
      </div>

      <!-- Open Positions -->
      <div class="card">
        <div class="card-head">
          <h2>Open Positions</h2>
          <span class="muted-mono" id="pos-updated">Live mark-to-market</span>
        </div>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Symbol</th>
                <th class="num">Qty</th>
                <th class="num">Avg Cost</th>
                <th class="num">Last Price</th>
                <th class="num">Market Value</th>
                <th class="num">Unrealized P&amp;L</th>
                <th>Stop / Target</th>
                <th>Thesis &amp; Stage</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody id="positions-tbody">
              <tr><td colspan="9" class="empty">No open positions yet. Place a paper order above to begin.</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Pending Limit Orders -->
      <div class="card" id="pending-card">
        <div class="card-head">
          <h2>Pending Limit Orders</h2>
          <span class="muted-mono" id="pending-count">0 pending</span>
        </div>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>ID</th>
                <th>Symbol</th>
                <th>Side</th>
                <th class="num">Qty</th>
                <th class="num">Limit $</th>
                <th>Thesis</th>
                <th>Created</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody id="pending-tbody">
              <tr><td colspan="8" class="empty">No pending limit orders.</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Order History -->
      <div class="card">
        <div class="card-head">
          <h2>Order History</h2>
          <span class="muted-mono" id="orders-count">0 orders</span>
        </div>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Time (UTC)</th>
                <th>Symbol</th>
                <th>Side</th>
                <th>Type</th>
                <th class="num">Qty</th>
                <th class="num">Fill / Limit $</th>
                <th class="num">Realized P&amp;L</th>
                <th>Status</th>
                <th>Stage / Notes</th>
                <th>Source</th>
              </tr>
            </thead>
            <tbody id="orders-tbody">
              <tr><td colspan="10" class="empty">No orders placed yet.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ==================== TAB 2: BACKTESTING LAB ==================== -->
    <section id="tab-backtest" class="tab-panel">
      <div class="card">
        <div class="card-head">
          <h2>Backtest Configuration</h2>
          <span class="muted-mono">Daily bars · Up to 10+ years · E(x) &amp; Monte Carlo included</span>
        </div>
        <form id="bt-form" class="bt-grid">
          <div class="field">
            <label for="bt-symbol">Ticker</label>
            <input id="bt-symbol" type="text" value="SPY" maxlength="12" required>
          </div>
          <div class="field">
            <label for="bt-strategy">Strategy</label>
            <select id="bt-strategy">
              <option value="sma_crossover">SMA Crossover (Trend)</option>
              <option value="rsi_reversion">RSI Mean Reversion</option>
              <option value="macd_momentum">MACD Momentum (12/26/9)</option>
              <option value="bollinger_breakout">Bollinger Band Breakout</option>
              <option value="buy_and_hold">Buy &amp; Hold (Benchmark)</option>
            </select>
          </div>
          <div class="field">
            <label for="bt-range">Lookback Horizon</label>
            <select id="bt-range">
              <option value="1y">1 Year</option>
              <option value="2y">2 Years</option>
              <option value="3y">3 Years</option>
              <option value="5y" selected>5 Years</option>
              <option value="10y">10 Years</option>
              <option value="max">Max Available</option>
            </select>
          </div>
          <div class="field">
            <label for="bt-capital">Initial Capital ($)</label>
            <input id="bt-capital" type="number" value="100000" min="1000" step="1000">
          </div>

          <!-- Dynamic Strategy Params -->
          <div class="field bt-param" data-for="sma_crossover">
            <label for="bt-fast">Fast SMA</label>
            <input id="bt-fast" type="number" value="20" min="2" max="200">
          </div>
          <div class="field bt-param" data-for="sma_crossover">
            <label for="bt-slow">Slow SMA</label>
            <input id="bt-slow" type="number" value="50" min="5" max="400">
          </div>
          <div class="field bt-param hidden" data-for="rsi_reversion">
            <label for="bt-rsi-period">RSI Period</label>
            <input id="bt-rsi-period" type="number" value="14" min="2" max="50">
          </div>
          <div class="field bt-param hidden" data-for="rsi_reversion">
            <label for="bt-rsi-buy">RSI Buy &le;</label>
            <input id="bt-rsi-buy" type="number" value="30" min="5" max="50">
          </div>
          <div class="field bt-param hidden" data-for="rsi_reversion">
            <label for="bt-rsi-sell">RSI Sell &ge;</label>
            <input id="bt-rsi-sell" type="number" value="70" min="50" max="95">
          </div>
          <div class="field bt-param hidden" data-for="bollinger_breakout">
            <label for="bt-bb-period">BB Period</label>
            <input id="bt-bb-period" type="number" value="20" min="5" max="100">
          </div>
          <div class="field bt-param hidden" data-for="bollinger_breakout">
            <label for="bt-bb-mult">StdDev Mult</label>
            <input id="bt-bb-mult" type="number" value="2.0" step="0.1" min="0.5" max="4.0">
          </div>

          <!-- Risk & Friction -->
          <div class="field">
            <label for="bt-sl">Stop-Loss (% · 0=off)</label>
            <input id="bt-sl" type="number" value="0" step="0.5" min="0" max="50">
          </div>
          <div class="field">
            <label for="bt-tp">Take-Profit (% · 0=off)</label>
            <input id="bt-tp" type="number" value="0" step="0.5" min="0" max="200">
          </div>
          <div class="field">
            <label for="bt-slip">Slippage (bps)</label>
            <input id="bt-slip" type="number" value="5" step="1" min="0" max="200">
          </div>
          <div class="field">
            <label for="bt-comm">Commission ($/trade)</label>
            <input id="bt-comm" type="number" value="0" step="0.5" min="0" max="100">
          </div>
          <div class="field">
            <label for="bt-start">Custom Start (opt.)</label>
            <input id="bt-start" type="date">
          </div>
          <div class="field">
            <label for="bt-end">Custom End (opt.)</label>
            <input id="bt-end" type="date">
          </div>

          <div class="bt-actions full">
            <button type="submit" id="btn-run-bt" class="btn btn-primary">▶ Run Backtest + Monte Carlo</button>
            <button type="button" id="btn-bt-to-paper" class="btn btn-ghost">Paper Trade This Ticker →</button>
            <span id="bt-status" class="muted-mono"></span>
          </div>
        </form>
      </div>

      <!-- Backtest Results -->
      <div id="bt-results" class="hidden">
        <div class="score-banner card">
          <div class="score-left">
            <div class="score-circle" id="bt-score-val">—</div>
            <div>
              <div class="eyebrow">Composite Strategy Score (0–100)</div>
              <h3 id="bt-verdict">—</h3>
              <span class="muted-mono" id="bt-meta-line">—</span>
            </div>
          </div>
          <div class="score-right">
            <span id="bt-source-pill" class="pill pill-muted">—</span>
          </div>
        </div>

        <div class="kpi-grid">
          <div class="kpi-card">
            <span class="kpi-label">Total Return</span>
            <div class="kpi-value" id="bt-ret">—</div>
            <span class="kpi-sub" id="bt-bh">vs Buy &amp; Hold: —</span>
          </div>
          <div class="kpi-card">
            <span class="kpi-label">Expected Value E(x)</span>
            <div class="kpi-value" id="bt-ev">—</div>
            <span class="kpi-sub" id="bt-pf">Profit Factor: —</span>
          </div>
          <div class="kpi-card">
            <span class="kpi-label">CAGR</span>
            <div class="kpi-value" id="bt-cagr">—</div>
            <span class="kpi-sub" id="bt-final-eq">Final: —</span>
          </div>
          <div class="kpi-card">
            <span class="kpi-label">Max Drawdown</span>
            <div class="kpi-value" id="bt-dd">—</div>
            <span class="kpi-sub">Peak-to-trough</span>
          </div>
          <div class="kpi-card">
            <span class="kpi-label">Sharpe / Sortino</span>
            <div class="kpi-value" id="bt-sharpe">—</div>
            <span class="kpi-sub" id="bt-winrate">Win Rate: —</span>
          </div>
        </div>

        <div class="card">
          <div class="card-head">
            <h2>Equity Curve vs Buy &amp; Hold Benchmark</h2>
            <span class="muted-mono">Includes configured slippage &amp; commission</span>
          </div>
          <div class="chart-wrap">
            <canvas id="bt-equity-chart"></canvas>
          </div>
        </div>

        <div class="two-col">
          <div class="card">
            <div class="card-head">
              <h2>Drawdown (%)</h2>
              <span class="muted-mono">Underwater curve</span>
            </div>
            <div class="chart-wrap chart-sm">
              <canvas id="bt-dd-chart"></canvas>
            </div>
          </div>

          <div class="card">
            <div class="card-head">
              <h2>Monte Carlo Resampling (500 Paths)</h2>
              <span class="muted-mono" id="mc-prob">—</span>
            </div>
            <div class="mc-stats" id="mc-stats"></div>
            <div class="chart-wrap chart-xs">
              <canvas id="bt-mc-chart"></canvas>
            </div>
          </div>
        </div>

        <div class="two-col">
          <div class="card">
            <div class="card-head">
              <h2>Year-by-Year Regime Breakdown</h2>
              <span class="muted-mono">Spot edge decay across market regimes</span>
            </div>
            <div class="table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Year</th>
                    <th class="num">Strategy %</th>
                    <th class="num">Buy &amp; Hold %</th>
                    <th class="num">Alpha %</th>
                  </tr>
                </thead>
                <tbody id="bt-yearly-tbody"></tbody>
              </table>
            </div>
          </div>

          <div class="card">
            <div class="card-head">
              <h2>Trades Log</h2>
              <span class="muted-mono" id="bt-trades-count">0 trades</span>
            </div>
            <div class="table-wrap max-h-table">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Entry</th>
                    <th>Exit</th>
                    <th class="num">Entry $</th>
                    <th class="num">Exit $</th>
                    <th class="num">P&amp;L $</th>
                    <th class="num">Ret %</th>
                    <th>Reason</th>
                  </tr>
                </thead>
                <tbody id="bt-trades-tbody"></tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <!-- Saved Backtest Runs -->
      <div class="card">
        <div class="card-head">
          <h2>Saved Backtest Runs</h2>
          <span class="muted-mono">Stored locally in SQLite</span>
        </div>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Ticker</th>
                <th>Strategy</th>
                <th>Period</th>
                <th class="num">Return %</th>
                <th class="num">CAGR %</th>
                <th class="num">Max DD %</th>
                <th class="num">Sharpe</th>
                <th class="num">E(x)</th>
                <th class="num">Score</th>
                <th>Source</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody id="saved-runs-tbody">
              <tr><td colspan="11" class="empty">Run a backtest above to save and compare results.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ==================== TAB 3: THESIS & GRADUATION ==================== -->
    <section id="tab-thesis" class="tab-panel">
      <div class="two-col">
        <div class="card">
          <div class="card-head">
            <h2>New Trading Thesis</h2>
            <span class="muted-mono">Paper → Small Live → Scaled Live</span>
          </div>
          <form id="thesis-form" class="form-grid">
            <div class="field">
              <label for="th-symbol">Symbol</label>
              <input id="th-symbol" type="text" placeholder="e.g. NVDA" required>
            </div>
            <div class="field">
              <label for="th-conviction">Conviction (1–5)</label>
              <select id="th-conviction">
                <option value="1">1 — Exploratory</option>
                <option value="2">2 — Low</option>
                <option value="3" selected>3 — Moderate</option>
                <option value="4">4 — High</option>
                <option value="5">5 — Core High Conviction</option>
              </select>
            </div>
            <div class="field full">
              <label for="th-title">Thesis Title</label>
              <input id="th-title" type="text" placeholder="e.g. AI capex breakout above 50-day SMA" required>
            </div>
            <div class="field full">
              <label for="th-hyp">Core Hypothesis</label>
              <textarea id="th-hyp" rows="2" placeholder="Why does this edge exist? What catalyst or regime supports it?"></textarea>
            </div>
            <div class="field">
              <label for="th-entry">Entry Criteria</label>
              <input id="th-entry" type="text" placeholder="e.g. Pullback to 20 SMA with RSI < 45">
            </div>
            <div class="field">
              <label for="th-inv">Invalidation / Stop Rule</label>
              <input id="th-inv" type="text" placeholder="e.g. Close below 50 SMA or -7% stop">
            </div>
            <div class="field">
              <label for="th-stage">Initial Stage</label>
              <select id="th-stage">
                <option value="paper">1. Paper Validation</option>
                <option value="small_live">2. Small Live</option>
                <option value="scaled_live">3. Scaled Live</option>
              </select>
            </div>
            <div class="field align-end">
              <button type="submit" class="btn btn-primary">Save Thesis</button>
            </div>
            <div id="thesis-feedback" class="feedback full hidden"></div>
          </form>
        </div>

        <div class="card">
          <div class="card-head">
            <h2>Graduation Playbook</h2>
            <span class="muted-mono">Disciplined scaling</span>
          </div>
          <div class="playbook">
            <div class="play-step">
              <span class="stage-badge stage-paper">1 · Paper</span>
              <p>Backtest over 5–10 years, verify positive <strong>Expected Value E(x)</strong>, and log paper trades against this thesis with zero real capital at risk.</p>
            </div>
            <div class="play-step">
              <span class="stage-badge stage-small_live">2 · Small Live</span>
              <p>Once paper execution matches backtest expectations across multiple setups, graduate to small real-money position sizing to test live fills and psychology.</p>
            </div>
            <div class="play-step">
              <span class="stage-badge stage-scaled_live">3 · Scaled Live</span>
              <p>Scale up only after positive expectancy holds in live execution. Monitor regime decay and retire the thesis if invalidation triggers.</p>
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-head">
          <h2>Active Theses</h2>
          <span class="muted-mono" id="theses-count">0 theses</span>
        </div>
        <div id="theses-list" class="theses-grid">
          <div class="empty">No theses saved yet. Create one above to track paper-to-live graduation.</div>
        </div>
      </div>
    </section>

    <!-- ==================== TAB 4: DATA & API STATUS ==================== -->
    <section id="tab-setup" class="tab-panel">
      <div class="card">
        <div class="card-head">
          <h2>Market Data Providers &amp; Shared <code>.env</code></h2>
          <button id="btn-clear-cache" class="btn btn-ghost btn-sm" type="button">Clear Disk Cache</button>
        </div>
        <p class="intro-sm">
          This app automatically reads optional API keys from <code>stocks/paper-trading/.env</code> first, then falls back to <code>stocks/mock-dashboard/.env</code>.
          When no paid/keyed market data provider is configured, it uses server-side <strong>Yahoo Finance v8</strong> (keyless) for quotes and 10+ year daily history, with deterministic labeled <code>SAMPLE DATA</code> as a final offline fallback.
        </p>
        <div class="table-wrap">
          <table class="data-table providers-table" role="table">
            <thead>
              <tr>
                <th>Provider</th>
                <th>Status</th>
                <th>Loaded From</th>
                <th>Env Variable</th>
                <th>Supports</th>
                <th>Notes</th>
              </tr>
            </thead>
            <tbody id="providers-tbody">
              <tr><td colspan="6" class="empty">Loading provider status…</td></tr>
            </tbody>
          </table>
        </div>
        <div class="sys-meta" id="sys-meta"></div>
      </div>
    </section>

    <footer class="footer">
      <span>Paper Trading &amp; Backtesting · Stocks Hog Local MAMP Workbench</span>
      <a href="PLAN.md" target="_blank">View PLAN.md</a>
    </footer>
  </div>

  <script src="assets/js/app.js"></script>
</body>
</html>
