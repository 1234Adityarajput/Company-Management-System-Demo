<?php
/**
 * Cloudflare D1 (SQLite over HTTPS REST API) Adapter
 * Drop-in mysqli / mysqli_result compatible wrapper for PHP 8.2+
 */

if (!defined('MYSQLI_ASSOC')) define('MYSQLI_ASSOC', 1);
if (!defined('MYSQLI_NUM')) define('MYSQLI_NUM', 2);
if (!defined('MYSQLI_BOTH')) define('MYSQLI_BOTH', 3);

class D1Result {
    public int $num_rows = 0;
    private array $rows = [];
    private int $cursor = 0;

    public function __construct(array $rows = []) {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
        $this->cursor = 0;
    }

    public function fetch_assoc(): ?array {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetch_row(): ?array {
        $row = $this->fetch_assoc();
        return $row !== null ? array_values($row) : null;
    }

    public function fetch_array(int $mode = MYSQLI_BOTH): ?array {
        $row = $this->fetch_assoc();
        if ($row === null) {
            return null;
        }
        if ($mode === MYSQLI_ASSOC) {
            return $row;
        }
        if ($mode === MYSQLI_NUM) {
            return array_values($row);
        }
        $both = array_values($row);
        foreach ($row as $k => $v) {
            $both[$k] = $v;
        }
        return $both;
    }

    public function fetch_all(int $mode = MYSQLI_NUM): array {
        $out = [];
        foreach ($this->rows as $row) {
            if ($mode === MYSQLI_ASSOC) {
                $out[] = $row;
            } elseif ($mode === MYSQLI_NUM) {
                $out[] = array_values($row);
            } else {
                $both = array_values($row);
                foreach ($row as $k => $v) {
                    $both[$k] = $v;
                }
                $out[] = $both;
            }
        }
        return $out;
    }

    public function data_seek(int $offset = 0): bool {
        if ($offset < 0 || ($this->num_rows > 0 && $offset >= $this->num_rows)) {
            return false;
        }
        $this->cursor = $offset;
        return true;
    }

    public function free(): void {
        $this->rows = [];
        $this->num_rows = 0;
        $this->cursor = 0;
    }

    public function free_result(): void {
        $this->free();
    }

    public function close(): void {
        $this->free();
    }
}

class D1Connection {
    private string $accountId;
    private string $databaseId;
    private string $apiToken;
    private string $endpoint;

    public string $error = '';
    public int $errno = 0;
    public int $insert_id = 0;
    public int $affected_rows = 0;
    public string $server_info = 'Cloudflare D1 (SQLite)';
    public bool $connected = false;

    public function __construct(string $accountId, string $databaseId, string $apiToken) {
        $this->accountId = trim($accountId);
        $this->databaseId = trim($databaseId);
        $this->apiToken = trim($apiToken);
        $this->endpoint = sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/d1/database/%s/query',
            rawurlencode($this->accountId),
            rawurlencode($this->databaseId)
        );
    }

    public function ping(): bool {
        $res = $this->query('SELECT 1 AS ok');
        $this->connected = ($res !== false);
        return $this->connected;
    }

    public function set_charset(string $charset): bool {
        return true;
    }

    public function real_escape_string($str): string {
        $s = str_replace("\0", '', (string)$str);
        return str_replace("'", "''", $s);
    }

    public function escape_string($str): string {
        return $this->real_escape_string($str);
    }

    /**
     * Execute a single SQL query (or multi-statement SQLite script) against Cloudflare D1.
     * Returns D1Result for SELECT/SHOW/PRAGMA queries, true for writes, false on error.
     */
    public function query(string $sql, array $params = []) {
        $this->error = '';
        $this->errno = 0;

        $trimmed = trim($sql);
        if ($trimmed === '') {
            return true;
        }

        // Handle MySQL session-only directives as harmless no-ops
        if (preg_match('/^\s*(SET\s+(?:FOREIGN_KEY_CHECKS|SQL_MODE|time_zone|NAMES)|START\s+TRANSACTION|COMMIT)\b/i', $trimmed)) {
            return true;
        }

        // Handle MySQL SHOW STATUS
        if (preg_match('/^\s*SHOW\s+STATUS\b/i', $trimmed)) {
            return new D1Result([['Variable_name' => 'Ssl_cipher', 'Value' => 'TLS_AES_256_GCM_SHA384 (Cloudflare D1 HTTPS)']]);
        }

        $translated = $this->translateSql($trimmed);
        $isRead = (bool)preg_match('/^\s*(?:SELECT|PRAGMA|WITH|EXPLAIN)\b/i', $translated);

        $response = $this->requestD1($translated, $params);
        if ($response === false) {
            return false;
        }

        $results = $response['result'] ?? [];
        if (empty($results) || !is_array($results)) {
            return $isRead ? new D1Result([]) : true;
        }

        $last = end($results);
        if (isset($last['meta']['last_row_id'])) {
            $this->insert_id = (int)$last['meta']['last_row_id'];
        }
        if (isset($last['meta']['changes'])) {
            $this->affected_rows = (int)$last['meta']['changes'];
        }

        if ($isRead) {
            $rows = isset($last['results']) && is_array($last['results']) ? $last['results'] : [];
            return new D1Result($rows);
        }

        return true;
    }

    /**
     * Execute a raw multi-statement SQLite dump (used by db_setup.php import).
     */
    public function executeBatch(string $sqlScript): array {
        $this->error = '';
        $response = $this->requestD1($sqlScript, [], 30);
        if ($response === false) {
            return ['success' => false, 'error' => $this->error, 'statements' => 0];
        }
        $results = $response['result'] ?? [];
        return ['success' => true, 'error' => '', 'statements' => is_array($results) ? count($results) : 0];
    }

    /**
     * Translate MySQL queries used in the codebase into SQLite-compatible SQL for D1.
     */
    public function translateSql(string $sql): string {
        // SHOW TABLES LIKE 'pattern'
        if (preg_match("/^\s*SHOW\s+TABLES\s+LIKE\s+'([^']+)'\s*;?\s*$/i", $sql, $m)) {
            $pat = $this->real_escape_string($m[1]);
            return "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE '{$pat}'";
        }

        // SHOW TABLES
        if (preg_match('/^\s*SHOW\s+TABLES\s*;?\s*$/i', $sql)) {
            return "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name";
        }

        // TRUNCATE [TABLE] `tbl`
        if (preg_match('/^\s*TRUNCATE\s+(?:TABLE\s+)?(`?[a-zA-Z0-9_]+`?)\s*;?\s*$/i', $sql, $m)) {
            return "DELETE FROM {$m[1]}";
        }

        // ORDER BY RAND() -> ORDER BY RANDOM()
        $sql = preg_replace('/\bRAND\s*\(\s*\)/i', 'RANDOM()', $sql);

        // unix_timestamp(`col`) or unix_timestamp(col) -> CAST(COALESCE(strftime('%s', col), 0) AS INTEGER)
        $sql = preg_replace('/\bunix_timestamp\s*\(\s*\)/i', "CAST(strftime('%s', 'now') AS INTEGER)", $sql);
        $sql = preg_replace('/\bunix_timestamp\s*\(\s*([^)]+)\s*\)/i', "CAST(COALESCE(strftime('%s', $1), 0) AS INTEGER)", $sql);

        // md5('literal') -> '<hex>'
        $sql = preg_replace_callback("/\bmd5\s*\(\s*'((?:[^'\\\\]|\\\\.|'')*)'\s*\)/i", function ($m) {
            $raw = str_replace(["''", "\\'", "\\\\", "\\\""], ["'", "'", "\\", "\""], $m[1]);
            return "'" . md5($raw) . "'";
        }, $sql);

        // INSERT [IGNORE] [INTO] tbl SET col1 = val1, ... -> INSERT INTO tbl (col1, ...) VALUES (val1, ...)
        $sql = $this->rewriteInsertSet($sql);

        return $sql;
    }

    private function rewriteInsertSet(string $sql): string {
        if (!preg_match('/^\s*INSERT\s+(?:(IGNORE)\s+)?(?:INTO\s+)?(`?[a-zA-Z0-9_]+`?)\s+SET\s+(.+?)\s*;?\s*$/is', $sql, $m)) {
            return $sql;
        }
        $ignore = !empty($m[1]) ? 'OR IGNORE ' : '';
        $table = $m[2];
        $setClause = $m[3];

        $assignments = $this->splitTopLevel($setClause, ',');
        $cols = [];
        $vals = [];

        foreach ($assignments as $assign) {
            $parts = $this->splitTopLevel($assign, '=', 2);
            if (count($parts) !== 2) {
                return $sql; // Bail out safely if unexpected format
            }
            $cols[] = trim($parts[0]);
            $vals[] = trim($parts[1]);
        }

        if (empty($cols)) {
            return $sql;
        }

        return "INSERT {$ignore}INTO {$table} (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
    }

    /**
     * Split SQL fragment by delimiter outside string literals, backticks, and parentheses.
     */
    private function splitTopLevel(string $text, string $delimiter, int $limit = 0): array {
        $len = strlen($text);
        $parts = [];
        $buf = '';
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $depth = 0;

        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            $next = ($i + 1 < $len) ? $text[$i + 1] : '';

            if ($inSingle) {
                $buf .= $ch;
                if ($ch === "'" && $next === "'") {
                    $buf .= $next;
                    $i++;
                } elseif ($ch === '\\' && $next !== '') {
                    $buf .= $next;
                    $i++;
                } elseif ($ch === "'") {
                    $inSingle = false;
                }
                continue;
            }

            if ($inDouble) {
                $buf .= $ch;
                if ($ch === '"' && $next === '"') {
                    $buf .= $next;
                    $i++;
                } elseif ($ch === '\\' && $next !== '') {
                    $buf .= $next;
                    $i++;
                } elseif ($ch === '"') {
                    $inDouble = false;
                }
                continue;
            }

            if ($inBacktick) {
                $buf .= $ch;
                if ($ch === '`') {
                    $inBacktick = false;
                }
                continue;
            }

            if ($ch === "'") {
                $inSingle = true;
                $buf .= $ch;
            } elseif ($ch === '"') {
                $inDouble = true;
                $buf .= $ch;
            } elseif ($ch === '`') {
                $inBacktick = true;
                $buf .= $ch;
            } elseif ($ch === '(') {
                $depth++;
                $buf .= $ch;
            } elseif ($ch === ')') {
                if ($depth > 0) $depth--;
                $buf .= $ch;
            } elseif ($ch === $delimiter && $depth === 0 && ($limit === 0 || count($parts) + 1 < $limit)) {
                $parts[] = $buf;
                $buf = '';
            } else {
                $buf .= $ch;
            }
        }

        $parts[] = $buf;
        return $parts;
    }

    private function requestD1(string $sql, array $params = [], int $timeout = 15) {
        $payloadArr = ['sql' => $sql];
        if (!empty($params)) {
            $payloadArr['params'] = array_values($params);
        }
        $payload = json_encode($payloadArr);
        if ($payload === false) {
            $this->error = 'Failed to encode D1 JSON payload';
            return false;
        }

        $rawResponse = false;
        $httpCode = 0;

        if (function_exists('curl_init')) {
            $ch = curl_init($this->endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $this->apiToken,
                    'Content-Type: application/json'
                ],
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $rawResponse = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($rawResponse === false) {
                $this->error = 'Cloudflare D1 cURL error: ' . curl_error($ch);
                curl_close($ch);
                return false;
            }
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Authorization: Bearer {$this->apiToken}\r\nContent-Type: application/json\r\n",
                    'content' => $payload,
                    'timeout' => $timeout,
                    'ignore_errors' => true,
                ]
            ]);
            $rawResponse = @file_get_contents($this->endpoint, false, $ctx);
            if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $hm)) {
                $httpCode = (int)$hm[1];
            }
            if ($rawResponse === false) {
                $err = error_get_last();
                $this->error = 'Cloudflare D1 HTTP error: ' . ($err['message'] ?? 'Request failed');
                return false;
            }
        }

        $decoded = json_decode($rawResponse, true);
        if (!is_array($decoded)) {
            $this->error = "Invalid JSON response from Cloudflare D1 (HTTP {$httpCode})";
            return false;
        }

        if (empty($decoded['success'])) {
            $errMsg = $decoded['errors'][0]['message'] ?? ("Cloudflare D1 request failed (HTTP {$httpCode})");
            $this->error = $errMsg;
            $this->errno = (int)($decoded['errors'][0]['code'] ?? $httpCode);
            return false;
        }

        return $decoded;
    }
}
?>
