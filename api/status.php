<?php
require_once dirname(__DIR__) . '/lib/config.php';
require_once dirname(__DIR__) . '/lib/market_data.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = pt_read_json_body();
    if (isset($body['action']) && $body['action'] === 'clear_cache') {
        $removed = pt_clear_cache();
        pt_json_response(array('ok' => true, 'removed_files' => $removed));
    }
}

$status = pt_provider_status();
pt_ensure_dirs();
$cacheFiles = glob(PT_CACHE_DIR . '/*.json');
$status['cache_files'] = is_array($cacheFiles) ? count($cacheFiles) : 0;
$status['ok'] = true;
pt_json_response($status);
