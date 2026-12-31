<?php
/**
 * Configuration & shared .env loader (PHP 7.4 compatible, zero dependencies).
 * Reads paper-trading/.env first, then falls back to ../mock-dashboard/.env.
 */

if (!defined('PT_ROOT')) {
    define('PT_ROOT', dirname(__DIR__));
}
if (!defined('PT_DATA_DIR')) {
    define('PT_DATA_DIR', PT_ROOT . '/data');
}
if (!defined('PT_CACHE_DIR')) {
    define('PT_CACHE_DIR', PT_DATA_DIR . '/cache');
}
if (!defined('PT_DB_PATH')) {
    define('PT_DB_PATH', PT_DATA_DIR . '/paper_trading.sqlite');
}

function pt_parse_env_file($path) {
    $vars = array();
    if (!is_file($path) || !is_readable($path)) {
        return $vars;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return $vars;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || substr($trimmed, 0, 1) === '#') {
            continue;
        }
        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));
        if (strlen($val) >= 2) {
            $first = substr($val, 0, 1);
            $last = substr($val, -1);
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $val = substr($val, 1, -1);
            }
        }
        if ($key !== '' && $val !== '') {
            $vars[$key] = $val;
        }
    }
    return $vars;
}

function pt_load_config() {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }

    $localEnvPath = PT_ROOT . '/.env';
    $mockEnvPath = dirname(PT_ROOT) . '/mock-dashboard/.env';

    $mockVars = pt_parse_env_file($mockEnvPath);
    $localVars = pt_parse_env_file($localEnvPath);

    $keys = array(
        'FINNHUB_API_KEY',
        'ALPHAVANTAGE_API_KEY',
        'TWELVEDATA_API_KEY',
        'TIINGO_API_TOKEN',
        'ALPACA_API_KEY_ID',
        'ALPACA_API_SECRET_KEY',
        'FMP_API_KEY',
        'MASSIVE_API_KEY',
    );

    $resolved = array();
    $sources = array();

    foreach ($keys as $k) {
        $envVal = getenv($k);
        if (isset($localVars[$k]) && $localVars[$k] !== '') {
            $resolved[$k] = $localVars[$k];
            $sources[$k] = 'paper-trading/.env';
        } elseif (isset($mockVars[$k]) && $mockVars[$k] !== '') {
            $resolved[$k] = $mockVars[$k];
            $sources[$k] = 'mock-dashboard/.env';
        } elseif ($envVal !== false && trim($envVal) !== '') {
            $resolved[$k] = trim($envVal);
            $sources[$k] = 'process env';
        } else {
            $resolved[$k] = '';
            $sources[$k] = 'not set';
        }
    }

    $cfg = array(
        'keys' => $resolved,
        'sources' => $sources,
        'local_env_exists' => is_file($localEnvPath),
        'mock_env_exists' => is_file($mockEnvPath),
        'local_env_path' => $localEnvPath,
        'mock_env_path' => $mockEnvPath,
    );
    return $cfg;
}

function pt_provider_status() {
    $cfg = pt_load_config();
    $k = $cfg['keys'];
    $s = $cfg['sources'];

    $providers = array(
        array(
            'id' => 'finnhub',
            'name' => 'Finnhub',
            'configured' => $k['FINNHUB_API_KEY'] !== '',
            'source' => $s['FINNHUB_API_KEY'],
            'supports' => array('quote'),
            'env_var' => 'FINNHUB_API_KEY',
            'note' => 'Real-time US quotes (free tier: 60 req/min)',
        ),
        array(
            'id' => 'tiingo',
            'name' => 'Tiingo',
            'configured' => $k['TIINGO_API_TOKEN'] !== '',
            'source' => $s['TIINGO_API_TOKEN'],
            'supports' => array('quote', 'history'),
            'env_var' => 'TIINGO_API_TOKEN',
            'note' => '10y+ EOD daily bars & IEX quotes',
        ),
        array(
            'id' => 'twelvedata',
            'name' => 'Twelve Data',
            'configured' => $k['TWELVEDATA_API_KEY'] !== '',
            'source' => $s['TWELVEDATA_API_KEY'],
            'supports' => array('quote', 'history'),
            'env_var' => 'TWELVEDATA_API_KEY',
            'note' => 'Quotes & multi-year daily bars',
        ),
        array(
            'id' => 'alpaca',
            'name' => 'Alpaca Market Data',
            'configured' => ($k['ALPACA_API_KEY_ID'] !== '' && $k['ALPACA_API_SECRET_KEY'] !== ''),
            'source' => ($k['ALPACA_API_KEY_ID'] !== '' ? $s['ALPACA_API_KEY_ID'] : 'not set'),
            'supports' => array('quote', 'history'),
            'env_var' => 'ALPACA_API_KEY_ID + ALPACA_API_SECRET_KEY',
            'note' => 'IEX quotes & historical bars',
        ),
        array(
            'id' => 'alphavantage',
            'name' => 'Alpha Vantage',
            'configured' => $k['ALPHAVANTAGE_API_KEY'] !== '',
            'source' => $s['ALPHAVANTAGE_API_KEY'],
            'supports' => array('quote', 'history'),
            'env_var' => 'ALPHAVANTAGE_API_KEY',
            'note' => 'Daily history & quotes (free tier: 25 req/day)',
        ),
        array(
            'id' => 'yahoo',
            'name' => 'Yahoo Finance (Keyless)',
            'configured' => true,
            'source' => 'built-in keyless fallback',
            'supports' => array('quote', 'history'),
            'env_var' => 'none required',
            'note' => 'Server-side delayed quotes & 10y+ daily OHLCV',
        ),
        array(
            'id' => 'sample',
            'name' => 'Deterministic Sample Data',
            'configured' => true,
            'source' => 'offline fallback (clearly labeled)',
            'supports' => array('quote', 'history'),
            'env_var' => 'none required',
            'note' => 'Used only if all live providers fail or rate-limit',
        ),
    );

    return array(
        'providers' => $providers,
        'local_env_exists' => $cfg['local_env_exists'],
        'mock_env_exists' => $cfg['mock_env_exists'],
        'php_version' => PHP_VERSION,
        'sqlite_available' => extension_loaded('pdo_sqlite'),
        'curl_available' => extension_loaded('curl'),
    );
}

function pt_json_response($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function pt_read_json_body() {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return array();
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : array();
}

function pt_sanitize_symbol($sym) {
    $clean = strtoupper(trim((string)$sym));
    $clean = preg_replace('/[^A-Z0-9.-^]/', '', $clean);
    if (strlen($clean) > 12) {
        $clean = substr($clean, 0, 12);
    }
    return $clean;
}
