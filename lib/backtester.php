<?php
/**
 * Quantitative Backtesting & Monte Carlo Engine (PHP 7.4 compatible).
 * Strategies: sma_crossover, rsi_reversion, macd_momentum, bollinger_breakout, buy_and_hold
 * Includes: commission, slippage bps, stop-loss %, take-profit %, Expected Value E(x),
 * Strategy Score (0-100), Year-by-Year regime breakdown, and Monte Carlo trade resampling.
 */

function pt_calc_sma($closes, $period) {
    $n = count($closes);
    $out = array_fill(0, $n, null);
    if ($period <= 0 || $n < $period) return $out;
    $sum = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $sum += $closes[$i];
        if ($i >= $period) {
            $sum -= $closes[$i - $period];
        }
        if ($i >= $period - 1) {
            $out[$i] = $sum / $period;
        }
    }
    return $out;
}

function pt_calc_ema($closes, $period) {
    $n = count($closes);
    $out = array_fill(0, $n, null);
    if ($period <= 0 || $n < $period) return $out;
    $k = 2.0 / ($period + 1.0);
    $sum = 0.0;
    for ($i = 0; $i < $period; $i++) {
        $sum += $closes[$i];
    }
    $ema = $sum / $period;
    $out[$period - 1] = $ema;
    for ($i = $period; $i < $n; $i++) {
        $ema = ($closes[$i] - $ema) * $k + $ema;
        $out[$i] = $ema;
    }
    return $out;
}

function pt_calc_rsi($closes, $period = 14) {
    $n = count($closes);
    $out = array_fill(0, $n, null);
    if ($n <= $period) return $out;

    $gainSum = 0.0;
    $lossSum = 0.0;
    for ($i = 1; $i <= $period; $i++) {
        $diff = $closes[$i] - $closes[$i - 1];
        if ($diff >= 0) $gainSum += $diff;
        else $lossSum += abs($diff);
    }
    $avgGain = $gainSum / $period;
    $avgLoss = $lossSum / $period;
    $out[$period] = ($avgLoss == 0.0) ? 100.0 : (100.0 - (100.0 / (1.0 + ($avgGain / $avgLoss))));

    for ($i = $period + 1; $i < $n; $i++) {
        $diff = $closes[$i] - $closes[$i - 1];
        $gain = $diff > 0 ? $diff : 0.0;
        $loss = $diff < 0 ? abs($diff) : 0.0;
        $avgGain = (($avgGain * ($period - 1)) + $gain) / $period;
        $avgLoss = (($avgLoss * ($period - 1)) + $loss) / $period;
        $out[$i] = ($avgLoss == 0.0) ? 100.0 : (100.0 - (100.0 / (1.0 + ($avgGain / $avgLoss))));
    }
    return $out;
}

function pt_calc_bollinger($closes, $period = 20, $mult = 2.0) {
    $n = count($closes);
    $mid = pt_calc_sma($closes, $period);
    $upper = array_fill(0, $n, null);
    $lower = array_fill(0, $n, null);
    for ($i = $period - 1; $i < $n; $i++) {
        $m = $mid[$i];
        $var = 0.0;
        for ($j = $i - $period + 1; $j <= $i; $j++) {
            $d = $closes[$j] - $m;
            $var += $d * $d;
        }
        $sd = sqrt($var / $period);
        $upper[$i] = $m + $mult * $sd;
        $lower[$i] = $m - $mult * $sd;
    }
    return array('mid' => $mid, 'upper' => $upper, 'lower' => $lower);
}

function pt_run_monte_carlo($tradeReturnsPct, $initialCapital, $iterations = 500) {
    $tradeCount = count($tradeReturnsPct);
    if ($tradeCount < 2) {
        return array(
            'iterations' => 0,
            'note' => 'Need at least 2 closed trades for Monte Carlo resampling.',
            'p5_equity' => round($initialCapital, 2),
            'median_equity' => round($initialCapital, 2),
            'p95_equity' => round($initialCapital, 2),
            'prob_profit_pct' => 0.0,
            'p95_drawdown_pct' => 0.0,
            'histogram' => array(),
        );
    }

    $finals = array();
    $maxDds = array();
    $profitable = 0;

    // Deterministic seed for reproducible results per trade list
    mt_srand(crc32(implode(',', $tradeReturnsPct)));

    for ($iter = 0; $iter < $iterations; $iter++) {
        $eq = (float)$initialCapital;
        $peak = $eq;
        $maxDd = 0.0;
        for ($t = 0; $t < $tradeCount; $t++) {
            $pick = $tradeReturnsPct[mt_rand(0, $tradeCount - 1)];
            $eq *= (1.0 + ($pick / 100.0));
            if ($eq > $peak) $peak = $eq;
            if ($peak > 0) {
                $dd = (($peak - $eq) / $peak) * 100.0;
                if ($dd > $maxDd) $maxDd = $dd;
            }
        }
        $finals[] = $eq;
        $maxDds[] = $maxDd;
        if ($eq > $initialCapital) $profitable++;
    }

    sort($finals);
    sort($maxDds);

    $p5 = $finals[(int)floor(0.05 * ($iterations - 1))];
    $p25 = $finals[(int)floor(0.25 * ($iterations - 1))];
    $p50 = $finals[(int)floor(0.50 * ($iterations - 1))];
    $p75 = $finals[(int)floor(0.75 * ($iterations - 1))];
    $p95 = $finals[(int)floor(0.95 * ($iterations - 1))];
    $p95Dd = $maxDds[(int)floor(0.95 * ($iterations - 1))];

    // Build 10-bucket histogram
    $minEq = $finals[0];
    $maxEq = $finals[$iterations - 1];
    $bins = 10;
    $span = max(1.0, $maxEq - $minEq);
    $step = $span / $bins;
    $hist = array();
    for ($b = 0; $b < $bins; $b++) {
        $hist[] = array(
            'from' => round($minEq + $b * $step, 0),
            'to' => round($minEq + ($b + 1) * $step, 0),
            'count' => 0,
        );
    }
    foreach ($finals as $f) {
        $idx = (int)floor(($f - $minEq) / $step);
        if ($idx >= $bins) $idx = $bins - 1;
        if ($idx < 0) $idx = 0;
        $hist[$idx]['count']++;
    }

    return array(
        'iterations' => $iterations,
        'trades_per_path' => $tradeCount,
        'p5_equity' => round($p5, 2),
        'p25_equity' => round($p25, 2),
        'median_equity' => round($p50, 2),
        'p75_equity' => round($p75, 2),
        'p95_equity' => round($p95, 2),
        'prob_profit_pct' => round(($profitable / $iterations) * 100.0, 1),
        'p95_drawdown_pct' => round($p95Dd, 2),
        'histogram' => $hist,
    );
}

function pt_run_backtest($bars, $opts) {
    $n = count($bars);
    if ($n < 30) {
        return array('ok' => false, 'error' => 'Not enough historical bars (need at least 30 trading days).');
    }

    $strategy = isset($opts['strategy']) ? (string)$opts['strategy'] : 'sma_crossover';
    $initialCapital = isset($opts['initial_capital']) ? max(100.0, (float)$opts['initial_capital']) : 100000.0;
    $commission = isset($opts['commission']) ? max(0.0, (float)$opts['commission']) : 0.0;
    $slippageBps = isset($opts['slippage_bps']) ? max(0.0, min(200.0, (float)$opts['slippage_bps'])) : 5.0;
    $stopLossPct = isset($opts['stop_loss_pct']) ? max(0.0, (float)$opts['stop_loss_pct']) : 0.0;
    $takeProfitPct = isset($opts['take_profit_pct']) ? max(0.0, (float)$opts['take_profit_pct']) : 0.0;

    $params = isset($opts['params']) && is_array($opts['params']) ? $opts['params'] : array();
    $fastPeriod = isset($params['fast']) ? max(2, (int)$params['fast']) : 20;
    $slowPeriod = isset($params['slow']) ? max($fastPeriod + 1, (int)$params['slow']) : 50;
    $rsiPeriod = isset($params['rsi_period']) ? max(2, (int)$params['rsi_period']) : 14;
    $rsiBuy = isset($params['rsi_buy']) ? (float)$params['rsi_buy'] : 30.0;
    $rsiSell = isset($params['rsi_sell']) ? (float)$params['rsi_sell'] : 70.0;
    $bbPeriod = isset($params['bb_period']) ? max(5, (int)$params['bb_period']) : 20;
    $bbMult = isset($params['bb_mult']) ? max(0.5, (float)$params['bb_mult']) : 2.0;

    $closes = array();
    foreach ($bars as $b) {
        $closes[] = (float)$b['close'];
    }

    // Precompute indicators
    $smaFast = ($strategy === 'sma_crossover') ? pt_calc_sma($closes, $fastPeriod) : array();
    $smaSlow = ($strategy === 'sma_crossover') ? pt_calc_sma($closes, $slowPeriod) : array();
    $rsi = ($strategy === 'rsi_reversion') ? pt_calc_rsi($closes, $rsiPeriod) : array();
    $ema12 = ($strategy === 'macd_momentum') ? pt_calc_ema($closes, 12) : array();
    $ema26 = ($strategy === 'macd_momentum') ? pt_calc_ema($closes, 26) : array();
    $macdLine = array_fill(0, $n, null);
    $macdSignal = array_fill(0, $n, null);
    if ($strategy === 'macd_momentum') {
        $macdRaw = array();
        for ($i = 0; $i < $n; $i++) {
            if ($ema12[$i] !== null && $ema26[$i] !== null) {
                $macdLine[$i] = $ema12[$i] - $ema26[$i];
                $macdRaw[] = $macdLine[$i];
            }
        }
        $sigCalc = pt_calc_ema($macdRaw, 9);
        $offset = $n - count($macdRaw);
        for ($j = 0; $j < count($sigCalc); $j++) {
            $macdSignal[$offset + $j] = $sigCalc[$j];
        }
    }
    $bb = ($strategy === 'bollinger_breakout') ? pt_calc_bollinger($closes, $bbPeriod, $bbMult) : null;

    // Simulation state
    $cash = $initialCapital;
    $shares = 0.0;
    $entryPrice = 0.0;
    $entryDate = '';
    $entryCost = 0.0;

    $slip = $slippageBps / 10000.0;
    $trades = array();
    $equityCurve = array();
    $dailyReturns = array();
    $prevEquity = $initialCapital;

    $firstClose = $closes[0];
    $bhShares = $firstClose > 0 ? ($initialCapital / $firstClose) : 0.0;

    $peakEquity = $initialCapital;
    $maxDrawdownPct = 0.0;

    $yearlyStart = array();
    $yearlyEnd = array();

    for ($i = 0; $i < $n; $i++) {
        $bar = $bars[$i];
        $date = $bar['date'];
        $close = (float)$bar['close'];
        $low = (float)$bar['low'];
        $high = (float)$bar['high'];

        $wantEnter = false;
        $wantExit = false;
        $exitReason = 'Signal';

        // Check stop-loss / take-profit intraday if holding
        if ($shares > 0.0) {
            if ($stopLossPct > 0.0 && $low <= $entryPrice * (1.0 - $stopLossPct / 100.0)) {
                $wantExit = true;
                $exitReason = 'Stop-Loss (' . $stopLossPct . '%)';
                $execPrice = $entryPrice * (1.0 - $stopLossPct / 100.0) * (1.0 - $slip);
            } elseif ($takeProfitPct > 0.0 && $high >= $entryPrice * (1.0 + $takeProfitPct / 100.0)) {
                $wantExit = true;
                $exitReason = 'Take-Profit (' . $takeProfitPct . '%)';
                $execPrice = $entryPrice * (1.0 + $takeProfitPct / 100.0) * (1.0 - $slip);
            }
        }

        if (!$wantExit) {
            if ($strategy === 'buy_and_hold') {
                if ($i === 0 && $shares <= 0.0) {
                    $wantEnter = true;
                }
            } elseif ($strategy === 'sma_crossover') {
                if ($i > 0 && $smaFast[$i] !== null && $smaSlow[$i] !== null && $smaFast[$i - 1] !== null && $smaSlow[$i - 1] !== null) {
                    if ($smaFast[$i] > $smaSlow[$i] && $smaFast[$i - 1] <= $smaSlow[$i - 1]) {
                        $wantEnter = true;
                    } elseif ($smaFast[$i] < $smaSlow[$i] && $smaFast[$i - 1] >= $smaSlow[$i - 1]) {
                        $wantExit = true;
                        $exitReason = 'SMA Death Cross';
                    }
                }
            } elseif ($strategy === 'rsi_reversion') {
                if ($rsi[$i] !== null) {
                    if ($rsi[$i] <= $rsiBuy) {
                        $wantEnter = true;
                    } elseif ($rsi[$i] >= $rsiSell) {
                        $wantExit = true;
                        $exitReason = 'RSI Overbought';
                    }
                }
            } elseif ($strategy === 'macd_momentum') {
                if ($i > 0 && $macdLine[$i] !== null && $macdSignal[$i] !== null && $macdLine[$i - 1] !== null && $macdSignal[$i - 1] !== null) {
                    if ($macdLine[$i] > $macdSignal[$i] && $macdLine[$i - 1] <= $macdSignal[$i - 1]) {
                        $wantEnter = true;
                    } elseif ($macdLine[$i] < $macdSignal[$i] && $macdLine[$i - 1] >= $macdSignal[$i - 1]) {
                        $wantExit = true;
                        $exitReason = 'MACD Bear Cross';
                    }
                }
            } elseif ($strategy === 'bollinger_breakout') {
                if ($bb['upper'][$i] !== null && $bb['mid'][$i] !== null) {
                    if ($close > $bb['upper'][$i]) {
                        $wantEnter = true;
                    } elseif ($close < $bb['mid'][$i]) {
                        $wantExit = true;
                        $exitReason = 'Below BB Mid';
                    }
                }
            }
            $execPrice = $close * (1.0 - $slip);
        }

        // Execute exit
        if ($wantExit && $shares > 0.0) {
            $proceeds = ($shares * $execPrice) - $commission;
            $pnl = $proceeds - $entryCost;
            $retPct = $entryCost > 0 ? ($pnl / $entryCost) * 100.0 : 0.0;
            $daysHeld = max(1, (int)round((strtotime($date) - strtotime($entryDate)) / 86400));

            $trades[] = array(
                'entry_date' => $entryDate,
                'exit_date' => $date,
                'entry_price' => round($entryPrice, 2),
                'exit_price' => round($execPrice, 2),
                'shares' => round($shares, 4),
                'pnl' => round($pnl, 2),
                'return_pct' => round($retPct, 2),
                'days_held' => $daysHeld,
                'reason' => $exitReason,
            );

            $cash += $proceeds;
            $shares = 0.0;
            $entryPrice = 0.0;
            $entryCost = 0.0;
            $entryDate = '';
        }

        // Execute entry
        if ($wantEnter && $shares <= 0.0 && $cash > $commission + 1.0) {
            $buyPrice = $close * (1.0 + $slip);
            $usable = $cash - $commission;
            $shares = $usable / $buyPrice;
            $entryPrice = $buyPrice;
            $entryDate = $date;
            $entryCost = $usable + $commission;
            $cash = 0.0;
        }

        // Mark to market
        $equity = $cash + ($shares * $close);
        $bhEquity = $bhShares * $close;
        if ($equity > $peakEquity) {
            $peakEquity = $equity;
        }
        $ddPct = $peakEquity > 0 ? (($peakEquity - $equity) / $peakEquity) * 100.0 : 0.0;
        if ($ddPct > $maxDrawdownPct) {
            $maxDrawdownPct = $ddPct;
        }

        if ($i > 0 && $prevEquity > 0) {
            $dailyReturns[] = ($equity - $prevEquity) / $prevEquity;
        }
        $prevEquity = $equity;

        $yr = substr($date, 0, 4);
        if (!isset($yearlyStart[$yr])) {
            $yearlyStart[$yr] = array('eq' => $equity, 'bh' => $bhEquity);
        }
        $yearlyEnd[$yr] = array('eq' => $equity, 'bh' => $bhEquity);

        $equityCurve[] = array(
            'date' => $date,
            'equity' => round($equity, 2),
            'benchmark' => round($bhEquity, 2),
            'drawdown_pct' => round(-$ddPct, 2),
            'close' => round($close, 2),
        );
    }

    // Close open position at final bar for trade accounting (marked as Open/End)
    $finalBar = $bars[$n - 1];
    if ($shares > 0.0) {
        $exitPrice = (float)$finalBar['close'];
        $proceeds = ($shares * $exitPrice) - $commission;
        $pnl = $proceeds - $entryCost;
        $retPct = $entryCost > 0 ? ($pnl / $entryCost) * 100.0 : 0.0;
        $daysHeld = max(1, (int)round((strtotime($finalBar['date']) - strtotime($entryDate)) / 86400));
        $trades[] = array(
            'entry_date' => $entryDate,
            'exit_date' => $finalBar['date'] . ' (Open)',
            'entry_price' => round($entryPrice, 2),
            'exit_price' => round($exitPrice, 2),
            'shares' => round($shares, 4),
            'pnl' => round($pnl, 2),
            'return_pct' => round($retPct, 2),
            'days_held' => $daysHeld,
            'reason' => 'End of Test (Mark-to-Market)',
        );
    }

    $finalEquity = $equityCurve[$n - 1]['equity'];
    $finalBenchmark = $equityCurve[$n - 1]['benchmark'];
    $totalReturnPct = (($finalEquity - $initialCapital) / $initialCapital) * 100.0;
    $bhReturnPct = (($finalBenchmark - $initialCapital) / $initialCapital) * 100.0;

    $years = max(1.0 / 365.0, (strtotime($finalBar['date']) - strtotime($bars[0]['date'])) / (365.25 * 86400));
    $cagrPct = ($finalEquity > 0) ? ((pow($finalEquity / $initialCapital, 1.0 / $years) - 1.0) * 100.0) : -100.0;
    $bhCagrPct = ($finalBenchmark > 0) ? ((pow($finalBenchmark / $initialCapital, 1.0 / $years) - 1.0) * 100.0) : -100.0;

    // Sharpe & Sortino (annualized, 252 trading days)
    $rc = count($dailyReturns);
    $meanR = $rc > 0 ? array_sum($dailyReturns) / $rc : 0.0;
    $varSum = 0.0;
    $downSum = 0.0;
    $downCnt = 0;
    foreach ($dailyReturns as $r) {
        $d = $r - $meanR;
        $varSum += $d * $d;
        if ($r < 0) {
            $downSum += $r * $r;
            $downCnt++;
        }
    }
    $stdR = $rc > 1 ? sqrt($varSum / ($rc - 1)) : 0.0;
    $downStd = $downCnt > 1 ? sqrt($downSum / $downCnt) : 0.0;
    $sharpe = $stdR > 0 ? ($meanR / $stdR) * sqrt(252.0) : 0.0;
    $sortino = $downStd > 0 ? ($meanR / $downStd) * sqrt(252.0) : 0.0;

    // Trade statistics & Expected Value E(x)
    $tradeCount = count($trades);
    $wins = 0;
    $losses = 0;
    $grossWin = 0.0;
    $grossLoss = 0.0;
    $tradeReturnsPct = array();
    foreach ($trades as $tr) {
        $tradeReturnsPct[] = (float)$tr['return_pct'];
        if ($tr['pnl'] > 0) {
            $wins++;
            $grossWin += $tr['pnl'];
        } else {
            $losses++;
            $grossLoss += abs($tr['pnl']);
        }
    }
    $winRate = $tradeCount > 0 ? ($wins / $tradeCount) : 0.0;
    $lossRate = $tradeCount > 0 ? ($losses / $tradeCount) : 0.0;
    $avgWin = $wins > 0 ? ($grossWin / $wins) : 0.0;
    $avgLoss = $losses > 0 ? ($grossLoss / $losses) : 0.0;
    $expectedValue = ($winRate * $avgWin) - ($lossRate * $avgLoss);
    $profitFactor = $grossLoss > 0 ? ($grossWin / $grossLoss) : ($grossWin > 0 ? 99.0 : 0.0);

    // Composite Strategy Score (0-100)
    $score = 0.0;
    $score += max(0.0, min(30.0, ($sharpe + 0.5) * 12.0));              // up to 30 pts for Sharpe
    $score += max(0.0, min(25.0, (1.0 - ($maxDrawdownPct / 50.0)) * 25.0)); // up to 25 pts for low drawdown
    $score += max(0.0, min(20.0, ($profitFactor / 2.5) * 20.0));        // up to 20 pts for Profit Factor
    $score += ($expectedValue > 0 ? 15.0 : 0.0);                        // 15 pts for positive E(x)
    $score += max(0.0, min(10.0, $winRate * 15.0));                     // up to 10 pts for win rate
    $strategyScore = (int)round(max(0, min(100, $score)));

    $verdict = 'Weak Edge — Needs Revision';
    if ($strategyScore >= 75) $verdict = 'Strong Candidate — Ready for Paper Validation';
    elseif ($strategyScore >= 55) $verdict = 'Moderate Edge — Paper Test with Tight Risk';
    elseif ($strategyScore >= 35) $verdict = 'Marginal — Check Regime Sensitivity';

    // Yearly regime breakdown
    $yearly = array();
    foreach ($yearlyStart as $yr => $st) {
        $en = $yearlyEnd[$yr];
        $sRet = $st['eq'] > 0 ? (($en['eq'] - $st['eq']) / $st['eq']) * 100.0 : 0.0;
        $bRet = $st['bh'] > 0 ? (($en['bh'] - $st['bh']) / $st['bh']) * 100.0 : 0.0;
        $yearly[] = array(
            'year' => $yr,
            'strategy_return_pct' => round($sRet, 2),
            'benchmark_return_pct' => round($bRet, 2),
            'alpha_pct' => round($sRet - $bRet, 2),
        );
    }

    // Downsample equity curve if > 400 points so UI charts stay snappy
    $curveOut = $equityCurve;
    if (count($curveOut) > 400) {
        $step = (int)ceil(count($curveOut) / 400);
        $sampled = array();
        for ($i = 0; $i < count($curveOut); $i += $step) {
            $sampled[] = $curveOut[$i];
        }
        if ($sampled[count($sampled) - 1]['date'] !== $curveOut[count($curveOut) - 1]['date']) {
            $sampled[] = $curveOut[count($curveOut) - 1];
        }
        $curveOut = $sampled;
    }

    $monteCarlo = pt_run_monte_carlo($tradeReturnsPct, $initialCapital, 500);

    return array(
        'ok' => true,
        'start_date' => $bars[0]['date'],
        'end_date' => $finalBar['date'],
        'bars_count' => $n,
        'metrics' => array(
            'initial_capital' => round($initialCapital, 2),
            'final_equity' => round($finalEquity, 2),
            'total_return_pct' => round($totalReturnPct, 2),
            'benchmark_return_pct' => round($bhReturnPct, 2),
            'alpha_pct' => round($totalReturnPct - $bhReturnPct, 2),
            'cagr_pct' => round($cagrPct, 2),
            'benchmark_cagr_pct' => round($bhCagrPct, 2),
            'max_drawdown_pct' => round($maxDrawdownPct, 2),
            'sharpe' => round($sharpe, 2),
            'sortino' => round($sortino, 2),
            'trade_count' => $tradeCount,
            'wins' => $wins,
            'losses' => $losses,
            'win_rate_pct' => round($winRate * 100.0, 1),
            'avg_win' => round($avgWin, 2),
            'avg_loss' => round($avgLoss, 2),
            'expected_value' => round($expectedValue, 2),
            'profit_factor' => round($profitFactor, 2),
            'strategy_score' => $strategyScore,
            'verdict' => $verdict,
        ),
        'yearly' => $yearly,
        'monte_carlo' => $monteCarlo,
        'equity_curve' => $curveOut,
        'trades' => $trades,
    );
}
