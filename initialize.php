<?php
$dev_data = array('id'=>'-1','firstname'=>'Developer','lastname'=>'','username'=>'dev_oretnom','password'=>'5da283a2d990e8d8512cf967df5bc0d0','last_login'=>'','date_updated'=>'','date_added'=>'');

if (file_exists(__DIR__ . '/.env')) {
    $env_lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($env_lines !== false) {
        foreach ($env_lines as $env_line) {
            $env_line = trim($env_line);
            if ($env_line === '' || $env_line[0] === '#') continue;
            $eq_pos = strpos($env_line, '=');
            if ($eq_pos === false) continue;
            $ek = trim(substr($env_line, 0, $eq_pos));
            $ev = trim(substr($env_line, $eq_pos + 1));
            if (strlen($ev) >= 2 && (($ev[0] === '"' && substr($ev, -1) === '"') || ($ev[0] === "'" && substr($ev, -1) === "'"))) {
                $ev = substr($ev, 1, -1);
            }
            if ($ek !== '' && getenv($ek) === false) {
                putenv("{$ek}={$ev}");
                $_ENV[$ek] = $ev;
                $_SERVER[$ek] = $ev;
            }
        }
    }
}

if (file_exists(__DIR__ . '/db_credentials.php')) {
    include_once(__DIR__ . '/db_credentials.php');
}

// Cloudflare D1 credentials (preferred when set)
$cf_api_token      = defined('CF_API_TOKEN') ? CF_API_TOKEN : (getenv('CF_API_TOKEN') ?: '');
$cf_account_id     = defined('CF_ACCOUNT_ID') ? CF_ACCOUNT_ID : (getenv('CF_ACCOUNT_ID') ?: '');
$cf_d1_database_id = defined('CF_D1_DATABASE_ID') ? CF_D1_DATABASE_ID : (getenv('CF_D1_DATABASE_ID') ?: '');

// Legacy MySQL fallback environment variables
$db_server = defined('DB_SERVER') ? DB_SERVER : (getenv('DB_SERVER') ?: (getenv('DB_HOST') ?: 'localhost'));
$db_port   = defined('DB_PORT') ? DB_PORT : (getenv('DB_PORT') ?: '3306');
$db_user   = defined('DB_USERNAME') ? DB_USERNAME : (getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: 'root'));
$db_pass   = defined('DB_PASSWORD') ? DB_PASSWORD : (getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''));
$db_name   = defined('DB_NAME') ? DB_NAME : (getenv('DB_NAME') ?: 'company_website_db');

$env_ssl = getenv('DB_SSL');
if ($env_ssl !== false) {
    $db_ssl = filter_var($env_ssl, FILTER_VALIDATE_BOOLEAN);
} else {
    $db_ssl = ($db_server !== 'localhost' && $db_server !== '127.0.0.1');
}

// Dynamic Base URL detection with Render reverse proxy support
if (!defined('base_url')) {
    if (getenv('BASE_URL')) {
        define('base_url', rtrim(getenv('BASE_URL'), '/') . '/');
    } else {
        $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
                 (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
        
        $host = isset($_SERVER['HTTP_X_FORWARDED_HOST']) ? $_SERVER['HTTP_X_FORWARDED_HOST'] : (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost');
        // If host has internal proxy port (e.g. 10000) while behind a reverse proxy, keep standard host
        if (isset($_SERVER['HTTP_X_FORWARDED_HOST'])) {
            $host_parts = explode(':', $_SERVER['HTTP_X_FORWARDED_HOST']);
            $host = $host_parts[0];
        }

        $script_dir = isset($_SERVER['SCRIPT_NAME']) ? dirname($_SERVER['SCRIPT_NAME']) : '';
        $script_dir = str_replace('\\', '/', $script_dir);
        $base = rtrim($script_dir, '/');
        if ($base === '.' || $base === '/') {
            $base = '';
        }
        // Strip trailing admin, classes, etc. if accessed directly
        if (preg_match('#/(admin|classes|inc|dist|plugins|build)(/.*)?$#i', $base)) {
            $base = preg_replace('#/(admin|classes|inc|dist|plugins|build)(/.*)?$#i', '', $base);
        }
        if ($base !== '' && $base[0] !== '/') {
            $base = '/' . $base;
        }
        define('base_url', $proto . '://' . $host . $base . '/');
    }
}

if (!defined('base_app')) define('base_app', str_replace('\\', '/', __DIR__) . '/');
if (!defined('dev_data')) define('dev_data', $dev_data);
if (!defined('CF_API_TOKEN')) define('CF_API_TOKEN', $cf_api_token);
if (!defined('CF_ACCOUNT_ID')) define('CF_ACCOUNT_ID', $cf_account_id);
if (!defined('CF_D1_DATABASE_ID')) define('CF_D1_DATABASE_ID', $cf_d1_database_id);
if (!defined('DB_SERVER')) define('DB_SERVER', $db_server);
if (!defined('DB_PORT')) define('DB_PORT', $db_port);
if (!defined('DB_USERNAME')) define('DB_USERNAME', $db_user);
if (!defined('DB_PASSWORD')) define('DB_PASSWORD', $db_pass);
if (!defined('DB_NAME')) define('DB_NAME', $db_name);
if (!defined('DB_SSL')) define('DB_SSL', $db_ssl);

if (!function_exists('db_is_connected')) {
    function db_is_connected($conn): bool {
        return ($conn instanceof mysqli) || ($conn instanceof D1Connection);
    }
}
if (!function_exists('db_is_result')) {
    function db_is_result($res): bool {
        return ($res instanceof mysqli_result) || ($res instanceof D1Result);
    }
}
?>
