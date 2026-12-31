<?php
require_once dirname(__DIR__) . '/lib/config.php';
require_once dirname(__DIR__) . '/lib/market_data.php';

$refresh = isset($_GET['refresh']) && $_GET['refresh'] === '1';

if (isset($_GET['symbols']) && trim((string)$_GET['symbols']) !== '') {
    $parts = explode(',', (string)$_GET['symbols']);
    $out = array();
    $count = 0;
    foreach ($parts as $p) {
        $sym = pt_sanitize_symbol($p);
        if ($sym === '' || isset($out[$sym])) continue;
        $out[$sym] = pt_fetch_quote($sym, $refresh);
        $count++;
        if ($count >= 12) break;
    }
    pt_json_response(array('ok' => true, 'quotes' => $out));
}

$symbol = isset($_GET['symbol']) ? pt_sanitize_symbol($_GET['symbol']) : 'AAPL';
if ($symbol === '') {
    pt_json_response(array('ok' => false, 'error' => 'Missing or invalid symbol'), 400);
}
$q = pt_fetch_quote($symbol, $refresh);
pt_json_response($q, $q['ok'] ? 200 : 400);
