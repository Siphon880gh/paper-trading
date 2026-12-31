<?php
require_once dirname(__DIR__) . '/lib/config.php';
require_once dirname(__DIR__) . '/lib/market_data.php';

$symbol = isset($_GET['symbol']) ? pt_sanitize_symbol($_GET['symbol']) : 'AAPL';
$range = isset($_GET['range']) ? trim((string)$_GET['range']) : '5y';
$start = isset($_GET['start']) ? trim((string)$_GET['start']) : '';
$end = isset($_GET['end']) ? trim((string)$_GET['end']) : '';
$refresh = isset($_GET['refresh']) && $_GET['refresh'] === '1';

if ($symbol === '') {
    pt_json_response(array('ok' => false, 'error' => 'Missing or invalid symbol'), 400);
}

$res = pt_fetch_history($symbol, $range, $start, $end, $refresh);
pt_json_response($res, $res['ok'] ? 200 : 400);
