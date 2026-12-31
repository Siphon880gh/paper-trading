(() => {
  'use strict';

  const state = {
    currentQuote: null,
    side: 'buy',
    account: null,
    theses: [],
    charts: {
      acctEquity: null,
      btEquity: null,
      btDd: null,
      btMc: null,
    },
  };

  // ---------- Helpers ----------
  const $ = (id) => document.getElementById(id);
  const fmtMoney = (v) => {
    const n = Number(v || 0);
    const sign = n < 0 ? '-' : '';
    return sign + '$' + Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  };
  const fmtSignedMoney = (v) => {
    const n = Number(v || 0);
    return (n > 0 ? '+' : '') + fmtMoney(n);
  };
  const fmtPct = (v) => {
    const n = Number(v || 0);
    return (n > 0 ? '+' : '') + n.toFixed(2) + '%';
  };
  const clsSign = (v) => (Number(v) > 0 ? 'pos' : Number(v) < 0 ? 'neg' : '');
  const esc = (s) => String(s || '').replace(/[&<>'"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[c]));

  async function api(path, opts = {}) {
    const res = await fetch(path, {
      headers: { 'Content-Type': 'application/json' },
      ...opts,
    });
    const data = await res.json();
    if (!res.ok || data.ok === false) {
      throw new Error(data.error || ('Request failed (' + res.status + ')'));
    }
    return data;
  }

  function showFeedback(elId, msg, isOk) {
    const el = $(elId);
    if (!el) return;
    el.textContent = msg;
    el.className = 'feedback full ' + (isOk ? 'ok' : 'err');
    el.classList.remove('hidden');
  }

  function setSampleBanner(isSample) {
    const b = $('sample-banner');
    if (isSample) b.classList.remove('hidden');
  }

  // ---------- Tabs ----------
  function switchTab(name) {
    document.querySelectorAll('.tab').forEach((t) => {
      const on = t.dataset.tab === name;
      t.classList.toggle('active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    document.querySelectorAll('.tab-panel').forEach((p) => {
      p.classList.toggle('active', p.id === 'tab-' + name);
    });
    if (name === 'setup') loadStatus();
    if (name === 'backtest') loadSavedRuns();
    if (name === 'thesis') loadTheses();
  }

  document.querySelectorAll('.tab').forEach((t) => {
    t.addEventListener('click', () => switchTab(t.dataset.tab));
  });

  // ---------- Quote Bar ----------
  async function fetchQuote(symbol, refresh = false) {
    const sym = String(symbol || '').trim().toUpperCase();
    if (!sym) return;
    $('quote-symbol-input').value = sym;
    $('ord-symbol').value = sym;
    $('qr-sym').textContent = sym;
    $('qr-price').textContent = '…';
    try {
      const q = await api('api/quote.php?symbol=' + encodeURIComponent(sym) + (refresh ? '&refresh=1' : ''));
      state.currentQuote = q;
      $('qr-price').textContent = fmtMoney(q.price);
      const chgEl = $('qr-chg');
      chgEl.textContent = fmtSignedMoney(q.change) + ' (' + fmtPct(q.change_pct) + ')';
      chgEl.className = 'qr-chg ' + clsSign(q.change);
      $('qr-hl').textContent = 'H: ' + fmtMoney(q.high) + ' · L: ' + fmtMoney(q.low);

      const srcEl = $('qr-source');
      srcEl.textContent = q.is_sample ? 'SAMPLE DATA' : q.source;
      srcEl.className = 'pill ' + (q.is_sample ? 'pill-sample' : 'pill-live');

      const gPill = $('global-source-pill');
      gPill.textContent = q.is_sample ? 'Feed: SAMPLE DATA' : ('Feed: ' + q.source);
      gPill.className = 'pill ' + (q.is_sample ? 'pill-sample' : 'pill-live');

      if (q.is_sample) setSampleBanner(true);
      updateOrderEstimate();
    } catch (err) {
      $('qr-price').textContent = 'Error';
      $('qr-chg').textContent = err.message;
    }
  }

  $('btn-fetch-quote').addEventListener('click', () => fetchQuote($('quote-symbol-input').value, true));
  $('quote-symbol-input').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { e.preventDefault(); fetchQuote($('quote-symbol-input').value, false); }
  });
  $('watchlist-chips').addEventListener('click', (e) => {
    const btn = e.target.closest('.chip');
    if (btn) fetchQuote(btn.dataset.sym, false);
  });
  $('btn-quote-to-bt').addEventListener('click', () => {
    $('bt-symbol').value = $('quote-symbol-input').value.trim().toUpperCase() || 'AAPL';
    switchTab('backtest');
  });

  // ---------- Order Ticket ----------
  $('side-toggle').addEventListener('click', (e) => {
    const btn = e.target.closest('.seg');
    if (!btn) return;
    state.side = btn.dataset.side;
    document.querySelectorAll('#side-toggle .seg').forEach((b) => b.classList.toggle('active', b === btn));
    const sub = $('btn-submit-order');
    sub.textContent = state.side === 'buy' ? 'Place Paper BUY' : 'Place Paper SELL';
    sub.classList.toggle('sell-mode', state.side === 'sell');
    updateOrderEstimate();
  });

  $('ord-type').addEventListener('change', () => {
    const isLim = $('ord-type').value === 'limit';
    $('field-limit-price').classList.toggle('hidden', !isLim);
    if (isLim && state.currentQuote && !$('ord-limit').value) {
      $('ord-limit').value = state.currentQuote.price;
    }
    updateOrderEstimate();
  });

  $('ord-size-mode').addEventListener('change', () => {
    const isNotional = $('ord-size-mode').value === 'notional';
    $('field-qty').classList.toggle('hidden', isNotional);
    $('field-notional').classList.toggle('hidden', !isNotional);
    updateOrderEstimate();
  });

  ['ord-qty', 'ord-notional', 'ord-limit'].forEach((id) => {
    $(id).addEventListener('input', updateOrderEstimate);
  });
  $('ord-symbol').addEventListener('change', () => fetchQuote($('ord-symbol').value, false));

  function updateOrderEstimate() {
    const q = state.currentQuote;
    const refPrice = ($('ord-type').value === 'limit' && Number($('ord-limit').value) > 0)
      ? Number($('ord-limit').value)
      : (q ? Number(q.price) : 0);
    if (!refPrice) {
      $('ord-est-cost').textContent = 'Est. value: —';
      return;
    }
    const mode = $('ord-size-mode').value;
    if (mode === 'qty') {
      const qty = Number($('ord-qty').value || 0);
      $('ord-est-cost').textContent = 'Est. ' + state.side.toUpperCase() + ': ' + fmtMoney(qty * refPrice) + ' (' + qty + ' sh @ ' + fmtMoney(refPrice) + ')';
    } else {
      const not = Number($('ord-notional').value || 0);
      const estSh = (not / refPrice).toFixed(4);
      $('ord-est-cost').textContent = 'Est. ' + state.side.toUpperCase() + ': ' + fmtMoney(not) + ' (~' + estSh + ' sh @ ' + fmtMoney(refPrice) + ')';
    }
  }

  $('order-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const mode = $('ord-size-mode').value;
    const payload = {
      symbol: $('ord-symbol').value.trim().toUpperCase(),
      side: state.side,
      order_type: $('ord-type').value,
      qty: mode === 'qty' ? Number($('ord-qty').value) : 0,
      notional: mode === 'notional' ? Number($('ord-notional').value) : 0,
      limit_price: $('ord-type').value === 'limit' ? Number($('ord-limit').value) : null,
      stop_loss: $('ord-sl').value ? Number($('ord-sl').value) : null,
      take_profit: $('ord-tp').value ? Number($('ord-tp').value) : null,
      thesis_id: $('ord-thesis').value ? Number($('ord-thesis').value) : null,
      stage: $('ord-stage').value,
      notes: $('ord-notes').value.trim(),
    };
    try {
      const res = await api('api/order.php', { method: 'POST', body: JSON.stringify(payload) });
      if (res.status === 'filled') {
        const pnlPart = res.realized_pnl !== null ? (' · Realized P&L: ' + fmtSignedMoney(res.realized_pnl)) : '';
        showFeedback('order-feedback', 'FILLED #' + res.order_id + ': ' + res.side.toUpperCase() + ' ' + res.qty + ' ' + res.symbol + ' @ ' + fmtMoney(res.fill_price) + pnlPart, true);
      } else {
        showFeedback('order-feedback', 'QUEUED LIMIT #' + res.order_id + ': ' + res.side.toUpperCase() + ' ' + res.qty + ' ' + res.symbol + ' @ ' + fmtMoney(res.limit_price), true);
      }
      $('ord-notes').value = '';
      await loadAccount(false);
    } catch (err) {
      showFeedback('order-feedback', err.message, false);
    }
  });

  // ---------- Account, Positions, Orders ----------
  async function loadAccount(refresh = false) {
    try {
      const data = await api('api/account.php' + (refresh ? '?refresh=1' : ''));
      state.account = data.account;
      const a = data.account;
      if (data.triggered_exits && data.triggered_exits.length) {
        showFeedback('order-feedback', data.triggered_exits.map((x) =>
          x.reason.toUpperCase() + ': CLOSED ' + x.symbol + ' (' + x.qty + ' sh @ ' + fmtMoney(x.fill_price) + ') · Realized P&L: ' + fmtSignedMoney(x.realized_pnl)
        ).join(' | '), true);
        loadTheses();
      }
      if (a.any_sample_data) setSampleBanner(true);

      $('kpi-equity').textContent = fmtMoney(a.equity);
      const tp = $('kpi-total-pnl');
      tp.textContent = fmtSignedMoney(a.total_pnl) + ' (' + fmtPct(a.total_pnl_pct) + ')';
      tp.className = 'kpi-sub ' + clsSign(a.total_pnl);

      $('kpi-cash').textContent = fmtMoney(a.cash);
      $('kpi-starting').textContent = 'Start: ' + fmtMoney(a.starting_cash);
      $('kpi-mktval').textContent = fmtMoney(a.market_value);
      $('kpi-pos-count').textContent = data.positions.length + ' open position' + (data.positions.length === 1 ? '' : 's');

      const ur = $('kpi-unrealized');
      ur.textContent = fmtSignedMoney(a.unrealized_pnl);
      ur.className = 'kpi-value ' + clsSign(a.unrealized_pnl);

      const rl = $('kpi-realized');
      rl.textContent = fmtSignedMoney(a.realized_pnl);
      rl.className = 'kpi-value ' + clsSign(a.realized_pnl);

      $('set-comm').value = a.commission_per_trade;
      $('set-slip').value = a.slippage_bps;

      renderPositions(data.positions);
      renderPending(data.pending_orders);
      renderOrders(data.orders);
      renderAcctEquityChart(data.equity_snapshots);
    } catch (err) {
      console.error('Account load error:', err);
    }
  }

  function renderPositions(rows) {
    const tb = $('positions-tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="9" class="empty">No open positions yet. Place a paper order above to begin.</td></tr>';
      return;
    }
    tb.innerHTML = rows.map((p) => {
      const sltp = (p.stop_loss ? ('SL ' + fmtMoney(p.stop_loss)) : '—') + ' / ' + (p.take_profit ? ('TP ' + fmtMoney(p.take_profit)) : '—');
      const sampleTag = p.is_sample ? ' <span class="pill pill-sample">SAMPLE</span>' : '';
      return '<tr>' +
        '<td><strong>' + esc(p.symbol) + '</strong>' + sampleTag + '</td>' +
        '<td class="num">' + p.qty + '</td>' +
        '<td class="num">' + fmtMoney(p.avg_cost) + '</td>' +
        '<td class="num">' + fmtMoney(p.price) + ' <span class="' + clsSign(p.day_change_pct) + '">(' + fmtPct(p.day_change_pct) + ')</span></td>' +
        '<td class="num">' + fmtMoney(p.market_value) + '</td>' +
        '<td class="num ' + clsSign(p.unrealized_pnl) + '">' + fmtSignedMoney(p.unrealized_pnl) + ' (' + fmtPct(p.unrealized_pnl_pct) + ')</td>' +
        '<td class="muted-mono">' + sltp + '</td>' +
        '<td><span class="stage-badge stage-' + esc(p.stage) + '">' + esc(p.stage.replace('_', ' ')) + '</span> ' + esc(p.thesis_title) + '</td>' +
        '<td><button class="btn btn-danger-ghost btn-xs btn-sell-all" data-sym="' + esc(p.symbol) + '" data-qty="' + (p.exact_qty !== undefined ? p.exact_qty : p.qty) + '" data-thesis="' + (p.thesis_id || '') + '" data-stage="' + esc(p.stage) + '">Sell All</button></td>' +
      '</tr>';
    }).join('');
  }

  $('positions-tbody').addEventListener('click', async (e) => {
    const btn = e.target.closest('.btn-sell-all');
    if (!btn) return;
    const sym = btn.dataset.sym;
    const qty = Number(btn.dataset.qty);
    try {
      const res = await api('api/order.php', {
        method: 'POST',
        body: JSON.stringify({ symbol: sym, side: 'sell', order_type: 'market', qty, thesis_id: btn.dataset.thesis ? Number(btn.dataset.thesis) : null, stage: btn.dataset.stage || 'paper' }),
      });
      showFeedback('order-feedback', 'CLOSED ' + sym + ' (' + qty + ' sh @ ' + fmtMoney(res.fill_price) + ') · Realized P&L: ' + fmtSignedMoney(res.realized_pnl), true);
      await loadAccount(false);
    } catch (err) {
      showFeedback('order-feedback', err.message, false);
    }
  });

  function renderPending(rows) {
    $('pending-count').textContent = rows.length + ' pending';
    const tb = $('pending-tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="8" class="empty">No pending limit orders.</td></tr>';
      return;
    }
    tb.innerHTML = rows.map((o) => '<tr>' +
      '<td class="muted-mono">#' + o.id + '</td>' +
      '<td><strong>' + esc(o.symbol) + '</strong></td>' +
      '<td class="' + (o.side === 'buy' ? 'pos' : 'neg') + '">' + esc(o.side.toUpperCase()) + '</td>' +
      '<td class="num">' + o.qty + '</td>' +
      '<td class="num">' + fmtMoney(o.limit_price) + '</td>' +
      '<td>' + esc(o.thesis_title || '—') + '</td>' +
      '<td class="muted-mono">' + esc(o.created_at.slice(0, 16).replace('T', ' ')) + '</td>' +
      '<td><button class="btn btn-danger-ghost btn-xs btn-cancel-ord" data-id="' + o.id + '">Cancel</button></td>' +
    '</tr>').join('');
  }

  $('pending-tbody').addEventListener('click', async (e) => {
    const btn = e.target.closest('.btn-cancel-ord');
    if (!btn) return;
    await api('api/order.php', { method: 'POST', body: JSON.stringify({ action: 'cancel', order_id: Number(btn.dataset.id) }) });
    await loadAccount(false);
  });

  function renderOrders(rows) {
    $('orders-count').textContent = rows.length + ' orders';
    const tb = $('orders-tbody');
    if (!rows.length) {
      tb.innerHTML = '<tr><td colspan="10" class="empty">No orders placed yet.</td></tr>';
      return;
    }
    tb.innerHTML = rows.map((o) => {
      const px = o.fill_price !== null ? fmtMoney(o.fill_price) : (o.limit_price !== null ? fmtMoney(o.limit_price) + ' (lim)' : '—');
      const rp = o.realized_pnl !== null ? '<span class="' + clsSign(o.realized_pnl) + '">' + fmtSignedMoney(o.realized_pnl) + '</span>' : '—';
      return '<tr>' +
        '<td class="muted-mono">' + esc(o.created_at.slice(0, 16).replace('T', ' ')) + '</td>' +
        '<td><strong>' + esc(o.symbol) + '</strong></td>' +
        '<td class="' + (o.side === 'buy' ? 'pos' : 'neg') + '">' + esc(o.side.toUpperCase()) + '</td>' +
        '<td class="muted-mono">' + esc(o.order_type) + '</td>' +
        '<td class="num">' + o.qty + '</td>' +
        '<td class="num">' + px + '</td>' +
        '<td class="num">' + rp + '</td>' +
        '<td><span class="pill pill-muted">' + esc(o.status) + '</span></td>' +
        '<td><span class="stage-badge stage-' + esc(o.stage) + '">' + esc(o.stage.replace('_', ' ')) + '</span> ' + esc(o.notes) + '</td>' +
        '<td class="muted-mono">' + esc(o.data_source) + '</td>' +
      '</tr>';
    }).join('');
  }

  function renderAcctEquityChart(snaps) {
    const ctx = $('acct-equity-chart').getContext('2d');
    if (state.charts.acctEquity) state.charts.acctEquity.destroy();
    const labels = snaps.map((s) => s.recorded_at.slice(5, 16).replace('T', ' '));
    const vals = snaps.map((s) => Number(s.equity));
    state.charts.acctEquity = new Chart(ctx, {
      type: 'line',
      data: {
        labels,
        datasets: [{
          label: 'Paper Equity ($)',
          data: vals,
          borderColor: '#63f4ad',
          backgroundColor: 'rgba(99,244,173,0.12)',
          fill: true,
          tension: 0.25,
          pointRadius: vals.length < 15 ? 3 : 0,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { color: '#91a39b', maxTicksLimit: 6 }, grid: { color: 'rgba(199,227,211,0.06)' } },
          y: { ticks: { color: '#91a39b', callback: (v) => '$' + Number(v).toLocaleString() }, grid: { color: 'rgba(199,227,211,0.06)' } },
        },
      },
    });
  }

  // Account buttons
  $('btn-check-limits').addEventListener('click', async () => {
    const res = await api('api/order.php', { method: 'POST', body: JSON.stringify({ action: 'check_limits' }) });
    showFeedback('order-feedback', 'Checked pending limits: ' + res.filled_count + ' filled.', true);
    await loadAccount(true);
  });
  $('btn-toggle-reset').addEventListener('click', () => $('reset-panel').classList.toggle('hidden'));
  $('btn-cancel-reset').addEventListener('click', () => $('reset-panel').classList.add('hidden'));
  $('btn-confirm-reset').addEventListener('click', async () => {
    const cash = Number($('reset-cash').value || 100000);
    await api('api/account.php', { method: 'POST', body: JSON.stringify({ action: 'reset', starting_cash: cash }) });
    $('reset-panel').classList.add('hidden');
    showFeedback('order-feedback', 'Paper account reset to ' + fmtMoney(cash), true);
    await loadAccount(false);
  });
  $('btn-save-friction').addEventListener('click', async () => {
    await api('api/account.php', {
      method: 'POST',
      body: JSON.stringify({
        action: 'settings',
        commission_per_trade: Number($('set-comm').value || 0),
        slippage_bps: Number($('set-slip').value || 5),
      }),
    });
    showFeedback('order-feedback', 'Saved execution friction settings.', true);
  });
  $('btn-refresh-all').addEventListener('click', () => {
    fetchQuote($('quote-symbol-input').value, true);
    loadAccount(true);
  });

  // ---------- Backtesting Lab ----------
  function syncStrategyParams() {
    const s = $('bt-strategy').value;
    document.querySelectorAll('.bt-param').forEach((el) => {
      el.classList.toggle('hidden', el.dataset.for !== s);
    });
  }
  $('bt-strategy').addEventListener('change', syncStrategyParams);
  syncStrategyParams();

  $('btn-bt-to-paper').addEventListener('click', () => {
    const sym = $('bt-symbol').value.trim().toUpperCase() || 'SPY';
    switchTab('paper');
    fetchQuote(sym, false);
  });

  $('bt-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    $('bt-status').textContent = 'Fetching historical bars & simulating…';
    $('btn-run-bt').disabled = true;

    const payload = {
      symbol: $('bt-symbol').value.trim().toUpperCase(),
      strategy: $('bt-strategy').value,
      range: $('bt-range').value,
      start_date: $('bt-start').value || '',
      end_date: $('bt-end').value || '',
      initial_capital: Number($('bt-capital').value || 100000),
      commission: Number($('bt-comm').value || 0),
      slippage_bps: Number($('bt-slip').value || 5),
      stop_loss_pct: Number($('bt-sl').value || 0),
      take_profit_pct: Number($('bt-tp').value || 0),
      params: {
        fast: Number($('bt-fast').value || 20),
        slow: Number($('bt-slow').value || 50),
        rsi_period: Number($('bt-rsi-period').value || 14),
        rsi_buy: Number($('bt-rsi-buy').value || 30),
        rsi_sell: Number($('bt-rsi-sell').value || 70),
        bb_period: Number($('bt-bb-period').value || 20),
        bb_mult: Number($('bt-bb-mult').value || 2.0),
      },
      save: true,
    };

    try {
      const res = await api('api/backtest.php', { method: 'POST', body: JSON.stringify(payload) });
      renderBacktestResult(res);
      $('bt-status').textContent = 'Completed (' + res.bars_count + ' trading days)';
      loadSavedRuns();
    } catch (err) {
      $('bt-status').textContent = 'Error: ' + err.message;
    } finally {
      $('btn-run-bt').disabled = false;
    }
  });

  function renderBacktestResult(res) {
    $('bt-results').classList.remove('hidden');
    const m = res.metrics;
    if (res.is_sample) setSampleBanner(true);

    const sc = $('bt-score-val');
    sc.textContent = m.strategy_score;
    sc.style.borderColor = m.strategy_score >= 70 ? '#63f4ad' : (m.strategy_score >= 45 ? '#f5c451' : '#ff6b7a');
    sc.style.color = sc.style.borderColor;

    $('bt-verdict').textContent = m.verdict;
    $('bt-meta-line').textContent = res.symbol + ' · ' + res.strategy + ' · ' + res.start_date + ' → ' + res.end_date + ' (' + res.bars_count + ' bars)';

    const sp = $('bt-source-pill');
    sp.textContent = res.is_sample ? 'SAMPLE DATA' : res.source;
    sp.className = 'pill ' + (res.is_sample ? 'pill-sample' : 'pill-live');

    const retEl = $('bt-ret');
    retEl.textContent = fmtPct(m.total_return_pct);
    retEl.className = 'kpi-value ' + clsSign(m.total_return_pct);
    $('bt-bh').textContent = 'Buy & Hold: ' + fmtPct(m.benchmark_return_pct) + ' (Alpha ' + fmtPct(m.alpha_pct) + ')';

    const evEl = $('bt-ev');
    evEl.textContent = fmtSignedMoney(m.expected_value) + ' / trade';
    evEl.className = 'kpi-value ' + clsSign(m.expected_value);
    $('bt-pf').textContent = 'Profit Factor: ' + m.profit_factor + ' · Avg W/L: ' + fmtMoney(m.avg_win) + ' / ' + fmtMoney(m.avg_loss);

    const cagrEl = $('bt-cagr');
    cagrEl.textContent = fmtPct(m.cagr_pct);
    cagrEl.className = 'kpi-value ' + clsSign(m.cagr_pct);
    $('bt-final-eq').textContent = 'Final: ' + fmtMoney(m.final_equity);

    const ddEl = $('bt-dd');
    ddEl.textContent = '-' + m.max_drawdown_pct.toFixed(2) + '%';
    ddEl.className = 'kpi-value neg';

    $('bt-sharpe').textContent = m.sharpe.toFixed(2) + ' / ' + m.sortino.toFixed(2);
    $('bt-winrate').textContent = 'Win Rate: ' + m.win_rate_pct + '% (' + m.wins + 'W / ' + m.losses + 'L · ' + m.trade_count + ' trades)';

    // Equity Curve Chart
    const eqCtx = $('bt-equity-chart').getContext('2d');
    if (state.charts.btEquity) state.charts.btEquity.destroy();
    const dates = res.equity_curve.map((p) => p.date);
    state.charts.btEquity = new Chart(eqCtx, {
      type: 'line',
      data: {
        labels: dates,
        datasets: [
          { label: 'Strategy Equity', data: res.equity_curve.map((p) => p.equity), borderColor: '#63f4ad', backgroundColor: 'rgba(99,244,173,0.1)', fill: true, pointRadius: 0, borderWidth: 2 },
          { label: 'Buy & Hold Benchmark', data: res.equity_curve.map((p) => p.benchmark), borderColor: '#6cc5ff', borderDash: [5, 4], fill: false, pointRadius: 0, borderWidth: 1.6 },
        ],
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { labels: { color: '#eaf3ef' } } },
        scales: {
          x: { ticks: { color: '#91a39b', maxTicksLimit: 8 }, grid: { color: 'rgba(199,227,211,0.06)' } },
          y: { ticks: { color: '#91a39b', callback: (v) => '$' + Number(v).toLocaleString() }, grid: { color: 'rgba(199,227,211,0.06)' } },
        },
      },
    });

    // Drawdown Chart
    const ddCtx = $('bt-dd-chart').getContext('2d');
    if (state.charts.btDd) state.charts.btDd.destroy();
    state.charts.btDd = new Chart(ddCtx, {
      type: 'line',
      data: {
        labels: dates,
        datasets: [{ label: 'Drawdown %', data: res.equity_curve.map((p) => p.drawdown_pct), borderColor: '#ff6b7a', backgroundColor: 'rgba(255,107,122,0.18)', fill: true, pointRadius: 0, borderWidth: 1.5 }],
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { color: '#91a39b', maxTicksLimit: 6 }, grid: { color: 'rgba(199,227,211,0.05)' } },
          y: { ticks: { color: '#91a39b', callback: (v) => v + '%' }, grid: { color: 'rgba(199,227,211,0.05)' } },
        },
      },
    });

    // Monte Carlo
    const mc = res.monte_carlo;
    $('mc-prob').textContent = mc.iterations ? ('Prob. Profit: ' + mc.prob_profit_pct + '%') : (mc.note || 'N/A');
    $('mc-stats').innerHTML =
      '<div class="mc-stat"><span>P5 (Worst 5%)</span><strong>' + fmtMoney(mc.p5_equity) + '</strong></div>' +
      '<div class="mc-stat"><span>Median (P50)</span><strong class="pos">' + fmtMoney(mc.median_equity) + '</strong></div>' +
      '<div class="mc-stat"><span>P95 (Best 5%)</span><strong>' + fmtMoney(mc.p95_equity) + '</strong></div>' +
      '<div class="mc-stat"><span>P95 Max DD</span><strong class="neg">-' + Number(mc.p95_drawdown_pct || 0).toFixed(1) + '%</strong></div>';

    const mcCtx = $('bt-mc-chart').getContext('2d');
    if (state.charts.btMc) state.charts.btMc.destroy();
    if (mc.histogram && mc.histogram.length) {
      state.charts.btMc = new Chart(mcCtx, {
        type: 'bar',
        data: {
          labels: mc.histogram.map((b) => '$' + Math.round(b.from / 1000) + 'k'),
          datasets: [{ label: 'Paths', data: mc.histogram.map((b) => b.count), backgroundColor: 'rgba(99,244,173,0.55)', borderRadius: 4 }],
        },
        options: {
          responsive: true, maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            x: { ticks: { color: '#91a39b', font: { size: 10 } }, grid: { display: false } },
            y: { ticks: { color: '#91a39b', font: { size: 10 } }, grid: { color: 'rgba(199,227,211,0.05)' } },
          },
        },
      });
    }

    // Yearly Regime Table
    $('bt-yearly-tbody').innerHTML = res.yearly.map((y) => '<tr>' +
      '<td class="muted-mono">' + esc(y.year) + '</td>' +
      '<td class="num ' + clsSign(y.strategy_return_pct) + '">' + fmtPct(y.strategy_return_pct) + '</td>' +
      '<td class="num ' + clsSign(y.benchmark_return_pct) + '">' + fmtPct(y.benchmark_return_pct) + '</td>' +
      '<td class="num ' + clsSign(y.alpha_pct) + '">' + fmtPct(y.alpha_pct) + '</td>' +
    '</tr>').join('');

    // Trades Table
    $('bt-trades-count').textContent = res.trades.length + ' trades';
    $('bt-trades-tbody').innerHTML = res.trades.length ? res.trades.map((t) => '<tr>' +
      '<td class="muted-mono">' + esc(t.entry_date) + '</td>' +
      '<td class="muted-mono">' + esc(t.exit_date) + '</td>' +
      '<td class="num">' + fmtMoney(t.entry_price) + '</td>' +
      '<td class="num">' + fmtMoney(t.exit_price) + '</td>' +
      '<td class="num ' + clsSign(t.pnl) + '">' + fmtSignedMoney(t.pnl) + '</td>' +
      '<td class="num ' + clsSign(t.return_pct) + '">' + fmtPct(t.return_pct) + '</td>' +
      '<td class="muted-mono">' + esc(t.reason) + '</td>' +
    '</tr>').join('') : '<tr><td colspan="7" class="empty">No trades triggered with these parameters.</td></tr>';
  }

  async function loadSavedRuns() {
    try {
      const data = await api('api/backtest.php');
      const tb = $('saved-runs-tbody');
      if (!data.runs.length) {
        tb.innerHTML = '<tr><td colspan="11" class="empty">Run a backtest above to save and compare results.</td></tr>';
        return;
      }
      tb.innerHTML = data.runs.map((r) => '<tr>' +
        '<td><strong>' + esc(r.symbol) + '</strong></td>' +
        '<td class="muted-mono">' + esc(r.strategy) + '</td>' +
        '<td class="muted-mono">' + esc(r.start_date) + ' → ' + esc(r.end_date) + '</td>' +
        '<td class="num ' + clsSign(r.total_return_pct) + '">' + fmtPct(r.total_return_pct) + '</td>' +
        '<td class="num ' + clsSign(r.cagr_pct) + '">' + fmtPct(r.cagr_pct) + '</td>' +
        '<td class="num neg">-' + Number(r.max_drawdown_pct).toFixed(2) + '%</td>' +
        '<td class="num">' + Number(r.sharpe).toFixed(2) + '</td>' +
        '<td class="num ' + clsSign(r.expected_value) + '">' + fmtSignedMoney(r.expected_value) + '</td>' +
        '<td class="num"><strong>' + r.strategy_score + '</strong></td>' +
        '<td class="muted-mono">' + esc(r.data_source) + '</td>' +
        '<td><button class="btn btn-danger-ghost btn-xs btn-del-run" data-id="' + r.id + '">Delete</button></td>' +
      '</tr>').join('');
    } catch (err) {
      console.error(err);
    }
  }

  $('saved-runs-tbody').addEventListener('click', async (e) => {
    const btn = e.target.closest('.btn-del-run');
    if (!btn) return;
    await api('api/backtest.php', { method: 'POST', body: JSON.stringify({ action: 'delete', id: Number(btn.dataset.id) }) });
    loadSavedRuns();
  });

  // ---------- Thesis & Graduation Journal ----------
  async function loadTheses() {
    try {
      const data = await api('api/thesis.php');
      state.theses = data.theses;
      // Sync order ticket dropdown
      const sel = $('ord-thesis');
      const prev = sel.value;
      sel.innerHTML = '<option value="">— None —</option>' +
        data.theses.map((t) => '<option value="' + t.id + '">[' + esc(t.symbol) + '] ' + esc(t.title) + '</option>').join('');
      if (prev) sel.value = prev;

      $('theses-count').textContent = data.theses.length + ' theses';
      const list = $('theses-list');
      if (!data.theses.length) {
        list.innerHTML = '<div class="empty">No theses saved yet. Create one above to track paper-to-live graduation.</div>';
        return;
      }

      const nextStage = { paper: 'small_live', small_live: 'scaled_live', scaled_live: 'retired', retired: 'paper' };
      const nextLabel = { paper: 'Graduate → Small Live', small_live: 'Graduate → Scaled Live', scaled_live: 'Retire', retired: 'Re-open Paper' };

      list.innerHTML = data.theses.map((t) => {
        const stars = '★'.repeat(Number(t.conviction)) + '☆'.repeat(5 - Number(t.conviction));
        return '<div class="thesis-card">' +
          '<div class="thesis-top">' +
            '<span class="thesis-sym">' + esc(t.symbol) + '</span>' +
            '<span class="stage-badge stage-' + esc(t.stage) + '">' + esc(t.stage.replace('_', ' ')) + '</span>' +
          '</div>' +
          '<div class="thesis-title">' + esc(t.title) + '</div>' +
          (t.hypothesis ? '<p class="thesis-body">' + esc(t.hypothesis) + '</p>' : '') +
          '<div class="thesis-meta">' +
            '<span>Conviction: ' + stars + '</span>' +
            '<span>Trades: ' + t.trade_count + '</span>' +
            '<span class="' + clsSign(t.realized_pnl) + '">Realized: ' + fmtSignedMoney(t.realized_pnl) + '</span>' +
          '</div>' +
          (t.entry_criteria ? '<div class="thesis-meta"><span>Entry: ' + esc(t.entry_criteria) + '</span></div>' : '') +
          (t.invalidation ? '<div class="thesis-meta"><span>Invalidation: ' + esc(t.invalidation) + '</span></div>' : '') +
          '<div class="thesis-actions">' +
            '<button class="btn btn-primary btn-xs btn-trade-thesis" data-id="' + t.id + '" data-sym="' + esc(t.symbol) + '" data-stage="' + esc(t.stage) + '">Trade</button>' +
            '<button class="btn btn-ghost btn-xs btn-adv-thesis" data-id="' + t.id + '" data-next="' + nextStage[t.stage] + '">' + nextLabel[t.stage] + '</button>' +
            '<button class="btn btn-ghost btn-xs btn-copy-prompt" data-id="' + t.id + '">Copy AI Prompt</button>' +
            '<button class="btn btn-danger-ghost btn-xs btn-del-thesis" data-id="' + t.id + '">Delete</button>' +
          '</div>' +
        '</div>';
      }).join('');
    } catch (err) {
      console.error(err);
    }
  }

  $('thesis-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      await api('api/thesis.php', {
        method: 'POST',
        body: JSON.stringify({
          symbol: $('th-symbol').value.trim().toUpperCase(),
          title: $('th-title').value.trim(),
          hypothesis: $('th-hyp').value.trim(),
          entry_criteria: $('th-entry').value.trim(),
          invalidation: $('th-inv').value.trim(),
          conviction: Number($('th-conviction').value),
          stage: $('th-stage').value,
        }),
      });
      $('thesis-form').reset();
      showFeedback('thesis-feedback', 'Thesis saved.', true);
      loadTheses();
    } catch (err) {
      showFeedback('thesis-feedback', err.message, false);
    }
  });

  $('theses-list').addEventListener('click', async (e) => {
    const tradeBtn = e.target.closest('.btn-trade-thesis');
    if (tradeBtn) {
      switchTab('paper');
      $('ord-thesis').value = tradeBtn.dataset.id;
      if (['paper', 'small_live', 'scaled_live'].includes(tradeBtn.dataset.stage)) {
        $('ord-stage').value = tradeBtn.dataset.stage;
      }
      fetchQuote(tradeBtn.dataset.sym, false);
      return;
    }
    const advBtn = e.target.closest('.btn-adv-thesis');
    if (advBtn) {
      await api('api/thesis.php', { method: 'POST', body: JSON.stringify({ action: 'update_stage', id: Number(advBtn.dataset.id), stage: advBtn.dataset.next }) });
      loadTheses();
      return;
    }
    const copyBtn = e.target.closest('.btn-copy-prompt');
    if (copyBtn) {
      const th = state.theses.find((x) => Number(x.id) === Number(copyBtn.dataset.id));
      if (th) {
        const prompt = [
          'Evaluate this stock trading thesis before I graduate it from ' + th.stage + ':',
          'Ticker: ' + th.symbol,
          'Thesis: ' + th.title,
          'Hypothesis: ' + (th.hypothesis || 'N/A'),
          'Entry Criteria: ' + (th.entry_criteria || 'N/A'),
          'Invalidation / Stop: ' + (th.invalidation || 'N/A'),
          'Conviction: ' + th.conviction + '/5',
          'Please challenge the bear case, check upcoming earnings/macro catalysts, and suggest a defined-risk paper trading test plan.',
        ].join('\n');
        navigator.clipboard.writeText(prompt).then(() => {
          copyBtn.textContent = 'Copied!';
          setTimeout(() => { copyBtn.textContent = 'Copy AI Prompt'; }, 1500);
        });
      }
      return;
    }
    const delBtn = e.target.closest('.btn-del-thesis');
    if (delBtn) {
      await api('api/thesis.php', { method: 'POST', body: JSON.stringify({ action: 'delete', id: Number(delBtn.dataset.id) }) });
      loadTheses();
    }
  });

  // ---------- Data & API Status ----------
  async function loadStatus() {
    try {
      const st = await api('api/status.php');
      $('providers-tbody').innerHTML = st.providers.map((p) => '<tr>' +
        '<td><strong>' + esc(p.name) + '</strong></td>' +
        '<td><span class="pill ' + (p.configured ? 'pill-live' : 'pill-muted') + '">' + (p.configured ? 'Ready' : 'Not Configured') + '</span></td>' +
        '<td class="muted-mono">' + esc(p.source) + '</td>' +
        '<td><code>' + esc(p.env_var) + '</code></td>' +
        '<td class="muted-mono">' + esc(p.supports.join(', ')) + '</td>' +
        '<td class="muted-mono">' + esc(p.note) + '</td>' +
      '</tr>').join('');
      $('sys-meta').innerHTML =
        '<span>PHP: ' + esc(st.php_version) + '</span>' +
        '<span>PDO SQLite: ' + (st.sqlite_available ? 'OK' : 'Missing') + '</span>' +
        '<span>cURL: ' + (st.curl_available ? 'OK' : 'Missing') + '</span>' +
        '<span>Cached responses: ' + st.cache_files + '</span>' +
        '<span>mock-dashboard/.env detected: ' + (st.mock_env_exists ? 'Yes' : 'No') + '</span>';
    } catch (err) {
      console.error(err);
    }
  }

  $('btn-clear-cache').addEventListener('click', async () => {
    const res = await api('api/status.php', { method: 'POST', body: JSON.stringify({ action: 'clear_cache' }) });
    alert('Cleared ' + res.removed_files + ' cached market data files.');
    loadStatus();
  });

  // ---------- Boot ----------
  loadTheses();
  loadAccount(false);
  fetchQuote('AAPL', false);
})();
