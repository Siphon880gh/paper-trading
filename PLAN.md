# Paper Trading & Backtesting Workbench — Build Plan

> Local MAMP PHP 7.4 app at `/Users/wengffung/dev/web/weng/stocks/paper-trading/`
> URL: `http://localhost:8888/weng/stocks/paper-trading/`

## Research & UpNote Inputs

This app synthesizes requirements from Weng's shared UpNote note (**Stocks Trading Tech**) and 25 related UpNote notes on paper trading and backtesting:

1. **Thesis-Driven Progression** (*Stocks Trading Tech*): Attach a written thesis to paper trades and track graduation from `Paper` -> `Small Live` -> `Scaled Live`, with AI-agent-ready JSON/prompt export (inspired by Open-Agent-Tools `open-paper-trading-mcp` and Tauric Research `TradingAgents`).
2. **Unified Paper Trading + Backtesting** (*Token Drain - Stocks Back Testing and Paper Trading*, *Stocks - Al Sheybani - Paper Trading*): Free local simulator with default **$100,000** virtual buying power (ThinkOrSwim paperMoney benchmark), zero vendor lock-in or 14-day trial limits.
3. **Expected Value E(x) & Strategy Scoring** (*Tim stock trader app*, *XnY App Stock - Dashboard for backtesting*): Compute per-trade Expected Value `E(x) = (WinRate * AvgWin) - (LossRate * AvgLoss)`, Profit Factor, Sharpe/Sortino, Max Drawdown, and a composite **Strategy Score (0–100)**.
4. **Monte Carlo Backtesting** (*XnY Processing power / trading stocks*): Resample realized trade returns across 500 Monte Carlo paths to quantify P5 / Median / P95 terminal equity and worst-case drawdown risk.
5. **10+ Year Horizon & Regime Decay** (*Stocks*, *Stocks - Armando*): Test strategies over 1Y, 3Y, 5Y, 10Y, or custom date ranges, with a **Year-by-Year Breakdown** to spot when a strategy's edge decays across market regimes.
6. **Realistic Execution Friction & Risk Controls** (*Stocks*, *Trader stocks*): Configurable commissions, slippage (bps), fixed % stop-loss, and take-profit targets.

---

## Dependency Graph (Epics & Milestones)

```mermaid
graph TD
    E1M1[E1-M1: Config & Shared .env Reader] --> E1M2[E1-M2: Market Data Adapter + Cache]
    E1M1 --> E2M1[E2-M1: SQLite Schema & Account Engine]
    E1M2 --> E2M2[E2-M2: Paper Order Execution & Limit Fills]
    E2M1 --> E2M2
    E2M1 --> E2M3[E2-M3: Thesis & Graduation Journal API]
    E1M2 --> E3M1[E3-M1: Historical Backtest Engine & Indicators]
    E3M1 --> E3M2[E3-M2: Metrics, E(x), Score & Year Breakdown]
    E3M2 --> E3M3[E3-M3: Monte Carlo Trade Resampling]
    E2M2 --> E4M1[E4-M1: Paper Trading Desk UI]
    E2M3 --> E4M3[E4-M3: Thesis & Agent Export UI]
    E3M3 --> E4M2[E4-M2: Backtesting Lab & Charts UI]
    E4M1 --> E5M1[E5-M1: Stocks Index Integration]
    E4M2 --> E5M1
    E4M3 --> E5M1
    E5M1 --> E5M2[E5-M2: PHP 7.4 Lint & Live MAMP Verification]
```

---

## Epics, Milestones & Build Prompts

### Epic 1: Market Data & Configuration Foundation
- [x] **E1-M1 — Config & Shared `.env` Loader** (`lib/config.php`, `.example.env`)
  - *Prompt*: Build a zero-dependency PHP 7.4 `.env` parser that loads keys from `paper-trading/.env` first and falls back to `../mock-dashboard/.env`, exposing masked provider availability for Finnhub, Alpha Vantage, Twelve Data, Tiingo, Alpaca, FMP, and Massive.
- [x] **E1-M2 — Market Data Proxy & Disk Cache** (`lib/market_data.php`, `api/quote.php`, `api/history.php`, `api/status.php`)
  - *Prompt*: Implement server-side quote and daily OHLCV fetchers prioritizing configured API keys, falling back to keyless Yahoo Finance v8 chart API, and finally deterministic labeled sample data if offline or rate-limited. Cache responses in `data/cache/`.

### Epic 2: Paper Trading Engine & Thesis Journal
- [x] **E2-M1 — SQLite Persistence Layer** (`lib/db.php`)
  - *Prompt*: Create a PDO SQLite schema in `data/paper_trading.sqlite` for `accounts`, `positions`, `orders`, `theses`, `equity_snapshots`, and `backtest_runs`, auto-seeding a $100,000 paper account on first boot.
- [x] **E2-M2 — Order Ticket, Market/Limit Execution & Mark-to-Market** (`api/account.php`, `api/order.php`)
  - *Prompt*: Support BUY/SELL market and limit orders (by shares or dollar notional), optional stop-loss/take-profit levels, commission/slippage accounting, average cost basis updates, realized/unrealized P&L, limit-order fill checking, and full account reset.
- [x] **E2-M3 — Thesis & Graduation Pipeline** (`api/thesis.php`)
  - *Prompt*: Build CRUD endpoints for trading theses with ticker, conviction (1–5), entry/invalidation rules, and progression stage (`paper` -> `small_live` -> `scaled_live`), linked to paper orders.

### Epic 3: Backtesting, Strategy Scoring & Monte Carlo Engine
- [x] **E3-M1 — Strategy Engine** (`lib/backtester.php`, `api/backtest.php`)
  - *Prompt*: Implement daily-bar backtesting for 5 strategies: **SMA Crossover**, **RSI Mean Reversion**, **MACD Momentum**, **Bollinger Band Breakout**, and **Buy & Hold** benchmark, with configurable commission, slippage (bps), stop-loss %, and take-profit %.
- [x] **E3-M2 — Quantitative Metrics & Regime Breakdown** (`lib/backtester.php`)
  - *Prompt*: Compute Total Return, CAGR, Max Drawdown, Sharpe Ratio, Sortino Ratio, Win Rate, Profit Factor, **Expected Value E(x)** per trade, composite **Strategy Score (0–100)**, and Year-by-Year performance table.
- [x] **E3-M3 — Monte Carlo Simulation & Run History** (`lib/backtester.php`, `api/backtest.php`)
  - *Prompt*: Run 500-iteration bootstrap trade-order resampling to report P5 / Median / P95 final equity, probability of profit, and P95 max drawdown. Save runs to SQLite for side-by-side comparison.

### Epic 4: Stocks Hog Terminal UI
- [x] **E4-M1 — Paper Trading Desk UI** (`index.php`, `assets/css/app.css`, `assets/js/app.js`)
  - *Prompt*: Match the Stocks Hog dark emerald terminal theme (`#091011`, `#101a1c`, `#63f4ad`, Manrope + DM Mono). Build live quote bar, order ticket, positions table with live P&L, pending limit orders with fill-check/cancel, order history, and account equity chart.
- [x] **E4-M2 — Backtesting Lab UI** (`assets/js/app.js`)
  - *Prompt*: Interactive strategy configurator (1Y/3Y/5Y/10Y/custom), Chart.js equity curve vs Buy-and-Hold + drawdown chart, KPI cards highlighting E(x) and Strategy Score, Monte Carlo distribution summary, year-by-year regime table, trades log, and saved runs comparison.
- [x] **E4-M3 — Thesis Journal & API Status UI** (`assets/js/app.js`)
  - *Prompt*: Thesis creation & graduation board (`Paper` -> `Small Live` -> `Scaled Live`), one-click AI agent thesis prompt copy, and Data/API Provider status tab showing shared `.env` detection.

### Epic 5: Integration & Verification
- [x] **E5-M1 — Link from `/stocks/index.html`**
  - *Prompt*: Add the Paper Trading & Backtesting app card to the `analysis` section of `/Users/wengffung/dev/web/weng/stocks/index.html`.
- [x] **E5-M2 — PHP 7.4 Lint & End-to-End MAMP Verification**
  - *Prompt*: Run `php -l` with MAMP PHP 7.4.33 on all PHP files and test live HTTP requests against `http://localhost:8888/weng/stocks/paper-trading/` (page load, quote fetch, paper order placement, backtest run, and cleanup/reset).
