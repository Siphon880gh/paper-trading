<?php
/**
 * Market Data Adapter (Quotes & Historical Daily OHLCV Bars)
 * Priority: Configured API keys (.env / ../mock-dashboard/.env) -> Yahoo Finance v8 (keyless) -> Labeled Sample Data.
 * PHP 7.4 compatible, zero dependencies.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

function pt_http_get($url, $headers = array(), $timeout = 12) {
    $defaultHeaders = array(
        'User-Agent: Mozilla/5.0',
        'Accept: application/json,text/plain,*/*',
    );
    $allHeaders = array_merge($defaultHeaders, $headers);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 6);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $allHeaders);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return array('ok' => ($body !== false && $code >= 200 && $code < 300), 'status' => $code, 'body' => (string)$body, 'error' => $err);
    }

    $ctx = stream_context_create(array(
        'http' => array(
            'method' => 'GET',
            'timeout' => $timeout,
            'header' => implode("\r\n", $allHeaders),
            'ignore_errors' => true,
        ),
    ));
    $body = @file_get_contents($url, false, $ctx);
    return array('ok' => ($body !== false), 'status' => $body !== false ? 200 : 0, 'body' => (string)$body, 'error' => '');
}

function pt_cache_get($key, $ttlSeconds) {
    pt_ensure_dirs();
    $file = PT_CACHE_DIR . '/' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $key) . '.json';
    if (!is_file($file)) {
        return null;
    }
    if ((time() - filemtime($file)) > $ttlSeconds) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function pt_cache_set($key, $data) {
    pt_ensure_dirs();
    $file = PT_CACHE_DIR . '/' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $key) . '.json';
    @file_put_contents($file, json_encode($data, JSON_UNESCAPED_SLASHES));
}

function pt_clear_cache() {
    pt_ensure_dirs();
    $files = glob(PT_CACHE_DIR . '/*.json');
    $count = 0;
    if (is_array($files)) {
        foreach ($files as $f) {
            if (@unlink($f)) {
                $count++;
            }
        }
    }
    return $count;
}

/**
 * Deterministic sample daily bars when offline or rate-limited (clearly labeled).
 */
function pt_generate_sample_bars($symbol, $days = 1260) {
    $seed = crc32(strtoupper($symbol));
    $basePrices = array(
        'AAPL' => 185.0, 'MSFT' => 415.0, 'NVDA' => 125.0, 'SPY' => 545.0,
        'QQQ' => 475.0, 'TSLA' => 235.0, 'AMZN' => 195.0, 'META' => 530.0,
        'GOOGL' => 172.0, 'AMD' => 155.0, 'PLTR' => 42.0,
    );
    $endPrice = isset($basePrices[$symbol]) ? $basePrices[$symbol] : (40.0 + ($seed % 260));
    $price = $endPrice * 0.55;

    $bars = array();
    $state = ($seed & 0x7fffffff) ?: 1234567;
    $ts = strtotime('-' . (int)($days * 1.45) . ' days');
    $today = strtotime('today');

    while ($ts <= $today) {
        $dow = (int)date('N', $ts);
        if ($dow <= 5) {
            // Deterministic LCG pseudo-random daily return
            $state = (1103515245 * $state + 12345) & 0x7fffffff;
            $u1 = ($state / 0x7fffffff);
            $state = (1103515245 * $state + 12345) & 0x7fffffff;
            $u2 = ($state / 0x7fffffff);

            $drift = 0.00045;
            $cycle = sin(count($bars) / 38.0) * 0.0035;
            $shock = ($u1 - 0.49) * 0.036;
            $ret = $drift + $cycle + $shock;

            $open = $price * (1.0 + ($u2 - 0.5) * 0.008);
            $close = max(1.0, $price * (1.0 + $ret));
            $high = max($open, $close) * (1.0 + abs($u1 - 0.5) * 0.018);
            $low = min($open, $close) * (1.0 - abs($u2 - 0.5) * 0.018);
            $vol = (int)(12000000 + ($u1 * 28000000));

            $bars[] = array(
                'date' => date('Y-m-d', $ts),
                'open' => round($open, 2),
                'high' => round($high, 2),
                'low' => round($low, 2),
                'close' => round($close, 2),
                'volume' => $vol,
            );
            $price = $close;
        }
        $ts = strtotime('+1 day', $ts);
    }

    if (count($bars) > $days) {
        $bars = array_slice($bars, -$days);
    }
    return $bars;
}

function pt_fetch_quote($symbol, $bypassCache = false) {
    $symbol = pt_sanitize_symbol($symbol);
    if ($symbol === '') {
        return array('ok' => false, 'error' => 'Invalid symbol');
    }

    $cacheKey = 'quote_' . $symbol;
    if (!$bypassCache) {
        $cached = pt_cache_get($cacheKey, 45);
        if ($cached !== null) {
            $cached['cached'] = true;
            return $cached;
        }
    }

    $cfg = pt_load_config();
    $keys = $cfg['keys'];
    $errors = array();

    // 1. Finnhub
    if ($keys['FINNHUB_API_KEY'] !== '') {
        $url = 'https://finnhub.io/api/v1/quote?symbol=' . rawurlencode($symbol) . '&token=' . rawurlencode($keys['FINNHUB_API_KEY']);
        $res = pt_http_get($url);
        if ($res['ok']) {
            $j = json_decode($res['body'], true);
            if (is_array($j) && isset($j['c']) && (float)$j['c'] > 0) {
                $price = (float)$j['c'];
                $prev = isset($j['pc']) && (float)$j['pc'] > 0 ? (float)$j['pc'] : $price;
                $out = array(
                    'ok' => true,
                    'symbol' => $symbol,
                    'price' => round($price, 2),
                    'prev_close' => round($prev, 2),
                    'change' => round($price - $prev, 2),
                    'change_pct' => $prev > 0 ? round((($price - $prev) / $prev) * 100, 2) : 0.0,
                    'high' => isset($j['h']) ? round((float)$j['h'], 2) : round($price, 2),
                    'low' => isset($j['l']) ? round((float)$j['l'], 2) : round($price, 2),
                    'open' => isset($j['o']) ? round((float)$j['o'], 2) : round($price, 2),
                    'volume' => 0,
                    'source' => 'Finnhub',
                    'is_sample' => false,
                    'as_of' => gmdate('Y-m-d\TH:i:s\Z'),
                    'cached' => false,
                );
                pt_cache_set($cacheKey, $out);
                return $out;
            }
        }
        $errors[] = 'Finnhub failed';
    }

    // 2. Tiingo IEX
    if ($keys['TIINGO_API_TOKEN'] !== '') {
        $url = 'https://api.tiingo.com/iex/' . rawurlencode($symbol) . '?token=' . rawurlencode($keys['TIINGO_API_TOKEN']);
        $res = pt_http_get($url);
        if ($res['ok']) {
            $j = json_decode($res['body'], true);
            if (is_array($j) && isset($j[0]['tngoLast']) && (float)$j[0]['tngoLast'] > 0) {
                $row = $j[0];
                $price = (float)$row['tngoLast'];
                $prev = isset($row['prevClose']) && (float)$row['prevClose'] > 0 ? (float)$row['prevClose'] : $price;
                $out = array(
                    'ok' => true,
                    'symbol' => $symbol,
                    'price' => round($price, 2),
                    'prev_close' => round($prev, 2),
                    'change' => round($price - $prev, 2),
                    'change_pct' => $prev > 0 ? round((($price - $prev) / $prev) * 100, 2) : 0.0,
                    'high' => isset($row['high']) ? round((float)$row['high'], 2) : round($price, 2),
                    'low' => isset($row['low']) ? round((float)$row['low'], 2) : round($price, 2),
                    'open' => isset($row['open']) ? round((float)$row['open'], 2) : round($price, 2),
                    'volume' => isset($row['volume']) ? (int)$row['volume'] : 0,
                    'source' => 'Tiingo',
                    'is_sample' => false,
                    'as_of' => gmdate('Y-m-d\TH:i:s\Z'),
                    'cached' => false,
                );
                pt_cache_set($cacheKey, $out);
                return $out;
            }
        }
        $errors[] = 'Tiingo failed';
    }

    // 3. Twelve Data
    if ($keys['TWELVEDATA_API_KEY'] !== '') {
        $url = 'https://api.twelvedata.com/quote?symbol=' . rawurlencode($symbol) . '&apikey=' . rawurlencode($keys['TWELVEDATA_API_KEY']);
        $res = pt_http_get($url);
        if ($res['ok']) {
            $j = json_decode($res['body'], true);
            if (is_array($j) && isset($j['close']) && (float)$j['close'] > 0) {
                $price = (float)$j['close'];
                $prev = isset($j['previous_close']) && (float)$j['previous_close'] > 0 ? (float)$j['previous_close'] : $price;
                $out = array(
                    'ok' => true,
                    'symbol' => $symbol,
                    'price' => round($price, 2),
                    'prev_close' => round($prev, 2),
                    'change' => round($price - $prev, 2),
                    'change_pct' => $prev > 0 ? round((($price - $prev) / $prev) * 100, 2) : 0.0,
                    'high' => isset($j['high']) ? round((float)$j['high'], 2) : round($price, 2),
                    'low' => isset($j['low']) ? round((float)$j['low'], 2) : round($price, 2),
                    'open' => isset($j['open']) ? round((float)$j['open'], 2) : round($price, 2),
                    'volume' => isset($j['volume']) ? (int)$j['volume'] : 0,
                    'source' => 'Twelve Data',
                    'is_sample' => false,
                    'as_of' => gmdate('Y-m-d\TH:i:s\Z'),
                    'cached' => false,
                );
                pt_cache_set($cacheKey, $out);
                return $out;
            }
        }
        $errors[] = 'Twelve Data failed';
    }

    // 4. Yahoo Finance v8 (keyless server-side fallback, query1 -> query2)
    $yUrl = 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode($symbol) . '?range=5d&interval=1d';
    $yRes = pt_http_get($yUrl);
    if (!$yRes['ok']) {
        $yRes = pt_http_get('https://query2.finance.yahoo.com/v8/finance/chart/' . rawurlencode($symbol) . '?range=5d&interval=1d');
    }
    if ($yRes['ok']) {
        $j = json_decode($yRes['body'], true);
        if (isset($j['chart']['result'][0]['meta'])) {
            $meta = $j['chart']['result'][0]['meta'];
            $price = isset($meta['regularMarketPrice']) ? (float)$meta['regularMarketPrice'] : 0.0;
            $prev = isset($meta['chartPreviousClose']) ? (float)$meta['chartPreviousClose'] : (isset($meta['previousClose']) ? (float)$meta['previousClose'] : $price);
            if ($price > 0) {
                $out = array(
                    'ok' => true,
                    'symbol' => $symbol,
                    'name' => isset($meta['shortName']) ? (string)$meta['shortName'] : (isset($meta['longName']) ? (string)$meta['longName'] : $symbol),
                    'exchange' => isset($meta['fullExchangeName']) ? (string)$meta['fullExchangeName'] : '',
                    'price' => round($price, 2),
                    'prev_close' => round($prev, 2),
                    'change' => round($price - $prev, 2),
                    'change_pct' => $prev > 0 ? round((($price - $prev) / $prev) * 100, 2) : 0.0,
                    'high' => isset($meta['regularMarketDayHigh']) ? round((float)$meta['regularMarketDayHigh'], 2) : round($price, 2),
                    'low' => isset($meta['regularMarketDayLow']) ? round((float)$meta['regularMarketDayLow'], 2) : round($price, 2),
                    'open' => round($prev, 2),
                    'volume' => isset($meta['regularMarketVolume']) ? (int)$meta['regularMarketVolume'] : 0,
                    'source' => 'Yahoo Finance',
                    'is_sample' => false,
                    'as_of' => gmdate('Y-m-d\TH:i:s\Z'),
                    'cached' => false,
                );
                pt_cache_set($cacheKey, $out);
                return $out;
            }
        }
    }
    $errors[] = 'Yahoo Finance unavailable';

    // 5. Clearly labeled sample fallback
    $bars = pt_generate_sample_bars($symbol, 10);
    $last = $bars[count($bars) - 1];
    $prevBar = $bars[count($bars) - 2];
    $price = (float)$last['close'];
    $prev = (float)$prevBar['close'];
    return array(
        'ok' => true,
        'symbol' => $symbol,
        'name' => $symbol . ' (Sample)',
        'price' => round($price, 2),
        'prev_close' => round($prev, 2),
        'change' => round($price - $prev, 2),
        'change_pct' => $prev > 0 ? round((($price - $prev) / $prev) * 100, 2) : 0.0,
        'high' => $last['high'],
        'low' => $last['low'],
        'open' => $last['open'],
        'volume' => $last['volume'],
        'source' => 'SAMPLE DATA (offline/rate-limited fallback)',
        'is_sample' => true,
        'fallback_reason' => implode('; ', $errors),
        'as_of' => gmdate('Y-m-d\TH:i:s\Z'),
        'cached' => false,
    );
}

function pt_fetch_history($symbol, $range = '5y', $startDate = '', $endDate = '', $bypassCache = false) {
    $symbol = pt_sanitize_symbol($symbol);
    if ($symbol === '') {
        return array('ok' => false, 'error' => 'Invalid symbol');
    }

    $allowedRanges = array('6mo', '1y', '2y', '3y', '5y', '10y', 'max');
    if (!in_array($range, $allowedRanges, true)) {
        $range = '5y';
    }

    $cacheKey = 'hist_' . $symbol . '_' . ($startDate !== '' ? $startDate . '_' . $endDate : $range);
    if (!$bypassCache) {
        $cached = pt_cache_get($cacheKey, 1800); // 30 min cache for daily bars
        if ($cached !== null) {
            $cached['cached'] = true;
            return $cached;
        }
    }

    $cfg = pt_load_config();
    $keys = $cfg['keys'];
    $errors = array();

    // Compute period1/period2 if custom dates given
    $p1 = 0;
    $p2 = time();
    if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        $p1 = strtotime($startDate . ' 00:00:00 UTC');
    }
    if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $p2 = strtotime($endDate . ' 23:59:59 UTC');
    }

    // 1. Tiingo EOD
    if ($keys['TIINGO_API_TOKEN'] !== '') {
        $sDate = $p1 > 0 ? gmdate('Y-m-d', $p1) : gmdate('Y-m-d', strtotime('-10 years'));
        $eDate = gmdate('Y-m-d', $p2);
        $url = 'https://api.tiingo.com/tiingo/daily/' . rawurlencode($symbol) . '/prices?startDate=' . $sDate . '&endDate=' . $eDate . '&token=' . rawurlencode($keys['TIINGO_API_TOKEN']);
        $res = pt_http_get($url);
        if ($res['ok']) {
            $j = json_decode($res['body'], true);
            if (is_array($j) && count($j) > 10) {
                $bars = array();
                foreach ($j as $row) {
                    $c = isset($row['adjClose']) ? (float)$row['adjClose'] : (float)$row['close'];
                    if ($c <= 0) continue;
                    $bars[] = array(
                        'date' => substr((string)$row['date'], 0, 10),
                        'open' => round((float)(isset($row['adjOpen']) ? $row['adjOpen'] : $row['open']), 2),
                        'high' => round((float)(isset($row['adjHigh']) ? $row['adjHigh'] : $row['high']), 2),
                        'low' => round((float)(isset($row['adjLow']) ? $row['adjLow'] : $row['low']), 2),
                        'close' => round($c, 2),
                        'volume' => isset($row['volume']) ? (int)$row['volume'] : 0,
                    );
                }
                if (count($bars) > 10) {
                    $out = array('ok' => true, 'symbol' => $symbol, 'bars' => $bars, 'source' => 'Tiingo', 'is_sample' => false, 'cached' => false);
                    pt_cache_set($cacheKey, $out);
                    return $out;
                }
            }
        }
        $errors[] = 'Tiingo history failed';
    }

    // 2. Twelve Data
    if ($keys['TWELVEDATA_API_KEY'] !== '') {
        $url = 'https://api.twelvedata.com/time_series?symbol=' . rawurlencode($symbol) . '&interval=1day&outputsize=5000&order=ASC&apikey=' . rawurlencode($keys['TWELVEDATA_API_KEY']);
        $res = pt_http_get($url);
        if ($res['ok']) {
            $j = json_decode($res['body'], true);
            if (isset($j['values']) && is_array($j['values']) && count($j['values']) > 10) {
                $bars = array();
                foreach ($j['values'] as $row) {
                    $d = substr((string)$row['datetime'], 0, 10);
                    if ($startDate !== '' && $d < $startDate) continue;
                    if ($endDate !== '' && $d > $endDate) continue;
                    $bars[] = array(
                        'date' => $d,
                        'open' => round((float)$row['open'], 2),
                        'high' => round((float)$row['high'], 2),
                        'low' => round((float)$row['low'], 2),
                        'close' => round((float)$row['close'], 2),
                        'volume' => isset($row['volume']) ? (int)$row['volume'] : 0,
                    );
                }
                if (count($bars) > 10) {
                    $out = array('ok' => true, 'symbol' => $symbol, 'bars' => $bars, 'source' => 'Twelve Data', 'is_sample' => false, 'cached' => false);
                    pt_cache_set($cacheKey, $out);
                    return $out;
                }
            }
        }
        $errors[] = 'Twelve Data history failed';
    }

    // 3. Yahoo Finance v8 chart (keyless, supports up to 10y / max)
    if ($p1 > 0) {
        $yUrl = 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode($symbol) . '?period1=' . $p1 . '&period2=' . $p2 . '&interval=1d';
    } else {
        $yUrl = 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode($symbol) . '?range=' . rawurlencode($range) . '&interval=1d';
    }

    $yRes = pt_http_get($yUrl);
    if (!$yRes['ok']) {
        $yRes = pt_http_get(str_replace('query1.finance.yahoo.com', 'query2.finance.yahoo.com', $yUrl));
    }
    if ($yRes['ok']) {
        $j = json_decode($yRes['body'], true);
        if (isset($j['chart']['result'][0]['timestamp']) && isset($j['chart']['result'][0]['indicators']['quote'][0])) {
            $res0 = $j['chart']['result'][0];
            $tsList = $res0['timestamp'];
            $q = $res0['indicators']['quote'][0];
            $adj = isset($res0['indicators']['adjclose'][0]['adjclose']) ? $res0['indicators']['adjclose'][0]['adjclose'] : null;

            $bars = array();
            $n = count($tsList);
            for ($i = 0; $i < $n; $i++) {
                $c = isset($q['close'][$i]) ? $q['close'][$i] : null;
                if ($c === null || (float)$c <= 0) continue;
                $rawClose = (float)$c;
                $adjClose = ($adj !== null && isset($adj[$i]) && $adj[$i] !== null && (float)$adj[$i] > 0) ? (float)$adj[$i] : $rawClose;
                $ratio = ($rawClose > 0) ? ($adjClose / $rawClose) : 1.0;

                $o = isset($q['open'][$i]) && $q['open'][$i] !== null ? (float)$q['open'][$i] * $ratio : $adjClose;
                $h = isset($q['high'][$i]) && $q['high'][$i] !== null ? (float)$q['high'][$i] * $ratio : $adjClose;
                $l = isset($q['low'][$i]) && $q['low'][$i] !== null ? (float)$q['low'][$i] * $ratio : $adjClose;
                $v = isset($q['volume'][$i]) && $q['volume'][$i] !== null ? (int)$q['volume'][$i] : 0;

                $d = gmdate('Y-m-d', (int)$tsList[$i]);
                if ($startDate !== '' && $d < $startDate) continue;
                if ($endDate !== '' && $d > $endDate) continue;

                $bars[] = array(
                    'date' => $d,
                    'open' => round($o, 2),
                    'high' => round($h, 2),
                    'low' => round($l, 2),
                    'close' => round($adjClose, 2),
                    'volume' => $v,
                );
            }

            if (count($bars) > 10) {
                $out = array(
                    'ok' => true,
                    'symbol' => $symbol,
                    'bars' => $bars,
                    'source' => 'Yahoo Finance',
                    'is_sample' => false,
                    'cached' => false,
                );
                pt_cache_set($cacheKey, $out);
                return $out;
            }
        }
    }
    $errors[] = 'Yahoo Finance history unavailable';

    // 4. Labeled sample data fallback
    $rangeDays = array('6mo' => 126, '1y' => 252, '2y' => 504, '3y' => 756, '5y' => 1260, '10y' => 2520, 'max' => 2520);
    $days = isset($rangeDays[$range]) ? $rangeDays[$range] : 1260;
    $bars = pt_generate_sample_bars($symbol, $days);
    if ($startDate !== '' || $endDate !== '') {
        $filtered = array();
        foreach ($bars as $b) {
            if ($startDate !== '' && $b['date'] < $startDate) continue;
            if ($endDate !== '' && $b['date'] > $endDate) continue;
            $filtered[] = $b;
        }
        if (count($filtered) > 10) {
            $bars = $filtered;
        }
    }

    return array(
        'ok' => true,
        'symbol' => $symbol,
        'bars' => $bars,
        'source' => 'SAMPLE DATA (offline/rate-limited fallback)',
        'is_sample' => true,
        'fallback_reason' => implode('; ', $errors),
        'cached' => false,
    );
}
