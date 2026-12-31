# Paper Trading & Backtesting

By Weng (Weng Fei Fung)

![Last Commit](https://img.shields.io/github/last-commit/Siphon880gh/paper-trading/main)
<a target="_blank" href="https://github.com/Siphon880gh" rel="nofollow"><img src="https://img.shields.io/badge/GitHub--blue?style=social&logo=GitHub" alt="Github" data-canonical-src="https://img.shields.io/badge/GitHub--blue?style=social&logo=GitHub" style="max-width:8.5ch;"></a>
<a target="_blank" href="https://www.linkedin.com/in/weng-fung/" rel="nofollow"><img src="https://img.shields.io/badge/LinkedIn-blue?style=flat&logo=linkedin&labelColor=blue" alt="Linked-In" data-canonical-src="https://img.shields.io/badge/LinkedIn-blue?style=flat&amp;logo=linkedin&amp;labelColor=blue" style="max-width:10ch;"></a>
<a target="_blank" href="https://www.youtube.com/@WengTeachesCode/" rel="nofollow"><img src="https://img.shields.io/badge/Youtube-red?style=flat&logo=youtube&labelColor=red" alt="Youtube" data-canonical-src="https://img.shields.io/badge/Youtube-red?style=flat&amp;logo=youtube&amp;labelColor=red" style="max-width:10ch;"></a>

GitHub: [Siphon880gh/paper-trading](https://github.com/Siphon880gh/paper-trading)

Paper Trading & Backtesting is a free, local web app for practicing trades with virtual money, testing trading strategies against historical prices, and keeping a journal of the reasoning behind each trade. The trading itself is fully simulated; the app does not send orders to a broker.

## Features

- **Paper Trading Desk.** Starts with a $100,000 virtual account. Place market and limit orders by number of shares or dollar amount, set stop-loss and take-profit levels, and configure commissions and slippage. The desk shows positions, realized and unrealized P&L, pending orders, order history, and an equity curve, and lets you reset the account.
- **Backtesting Lab.** Test SMA crossover, RSI mean reversion, MACD momentum, Bollinger Band breakout, and buy-and-hold strategies over 1, 3, 5, or 10 years or a custom date range. Results include total return, CAGR, maximum drawdown, Sharpe and Sortino ratios, profit factor, expected value per trade E(x), and a Strategy Score from 0 to 100.
- **Risk and consistency analysis.** Run 500 Monte Carlo resamplings of trade returns, review performance year by year, and save runs to compare them side by side.
- **Thesis & Graduation Journal.** Record entry and invalidation rules, link trades to a thesis, move theses from Paper to Small Live to Scaled Live or Retired, and copy a prompt for reviewing a thesis with an AI assistant.
- **Data & API Status.** See which market data providers are configured and clear the local data cache.

## Screenshots

The screenshots below show the app populated with demonstration trading data.

**Paper Trading Desk.** Account equity, the order ticket, equity history, and open positions with P&L, stop-loss, and take-profit levels.

![Paper Trading Desk with account equity, order ticket, equity curve, and open positions](docs/screenshots/paper-trading-desk.png)

**Pending orders and trade history.** Limit orders waiting for a price, alongside filled and cancelled market and limit orders.

![Pending limit orders and paper trading order history](docs/screenshots/paper-order-history.png)

**Backtesting Lab.** Strategy Score, expected value, profit factor, equity versus buy-and-hold, drawdown, and 500-path Monte Carlo results.

![Backtesting Lab showing strategy metrics, equity, drawdown, and Monte Carlo charts](docs/screenshots/backtesting-lab.png)

**Backtest details and saved runs.** Year-by-year performance, individual trades, and a comparison of saved strategies.

![Year-by-year backtest results, trade log, and saved backtest comparison](docs/screenshots/backtesting-saved-runs.png)

**Thesis & Graduation Journal.** Trading theses with entry and invalidation rules, tracked across Paper, Small Live, and Scaled Live stages.

![Thesis and Graduation Journal with theses at different stages](docs/screenshots/thesis-journal.png)

**Data & API Status.** Configured market data providers, the source of each configuration, and the local runtime and cache status.

![Data and API Status showing market data providers](docs/screenshots/data-api-status.png)


## Setup with MAMP

Requirements: MAMP (or another web server) with PHP 7.4, the PDO SQLite extension, and cURL. No Composer packages or build step are needed. Charts use Chart.js 4 from a CDN.

1. Place this folder in your MAMP web root. On the author's setup it is at `/Users/wengffung/dev/web/weng/stocks/paper-trading/`.
2. Make sure the `data/` directory is writable by the web server.
3. Start the MAMP servers and open [http://localhost:8888/weng/stocks/paper-trading/](http://localhost:8888/weng/stocks/paper-trading/). The app is also linked from the analysis section of the stocks index.

The first visit creates `data/paper_trading.sqlite` and seeds the $100,000 paper account. Market data responses are cached in `data/cache/`.

## Market data and API keys

API keys are optional. The app works out of the box with the keyless Yahoo Finance v8 chart API. If the configured providers and Yahoo Finance are unavailable, it falls back to clearly labeled **SAMPLE** data.

To use your own keys, copy the example file and fill in only the providers you want:

```bash
cp .example.env .env
```

| Variable | Provider |
|---|---|
| `FINNHUB_API_KEY` | Finnhub quotes |
| `TIINGO_API_TOKEN` | Tiingo quotes and daily history |
| `TWELVEDATA_API_KEY` | Twelve Data quotes and daily history |
| `ALPACA_API_KEY_ID` and `ALPACA_API_SECRET_KEY` | Alpaca quotes and daily history |
| `ALPHAVANTAGE_API_KEY` | Alpha Vantage quotes and daily history |
| `FMP_API_KEY`, `MASSIVE_API_KEY` | Read by the configuration loader, but not currently used to fetch data |

The app reads `.env` first, then falls back to `../mock-dashboard/.env`, and finally to the process environment. The local `.env` file, database, and cache are excluded from Git. Keep API keys only in local environment files.

## Protective exits

Stop-loss and take-profit levels are checked against the current quote whenever the account loads or you click **Check Limit Fills**. The app has no background process, so exits are processed only at those times. A position opened with real market data is not automatically closed on sample data.

## Project structure

- `index.php` — main page
- `api/` — JSON endpoints for status, quotes, history, account, orders, theses, and backtests
- `lib/` — configuration, SQLite persistence, market data, backtesting, and protective exits
- `assets/` — terminal UI styles and browser logic
- [PLAN.md](PLAN.md) — epics, milestones, and build prompts

## Verification

```bash
for f in index.php lib/*.php api/*.php; do
  /Applications/MAMP/bin/php/php7.4.33/bin/php -l "$f"
done

curl -s http://localhost:8888/weng/stocks/paper-trading/api/status.php
curl -s 'http://localhost:8888/weng/stocks/paper-trading/api/quote.php?symbol=AAPL'
```

For education and personal experimentation only. Not investment advice.
