<?php
if(!defined('DB_SERVER')){
    require_once(__DIR__ . "/../initialize.php");
}
require_once(__DIR__ . "/D1Connection.php");

class DBConnection{
    private static $shared_conn = null;
    private static $connect_attempted = false;
    private static $shared_error = null;

    private $cf_api_token;
    private $cf_account_id;
    private $cf_d1_database_id;

    private $host;
    private $port;
    private $username;
    private $password;
    private $database;
    private $ssl;
    
    public $conn;
    public $error = null;
    
    public function __construct(){
        // Cloudflare D1 credentials (preferred)
        $this->cf_api_token      = defined('CF_API_TOKEN') ? CF_API_TOKEN : (getenv('CF_API_TOKEN') ?: '');
        $this->cf_account_id     = defined('CF_ACCOUNT_ID') ? CF_ACCOUNT_ID : (getenv('CF_ACCOUNT_ID') ?: '');
        $this->cf_d1_database_id = defined('CF_D1_DATABASE_ID') ? CF_D1_DATABASE_ID : (getenv('CF_D1_DATABASE_ID') ?: '');

        // Safe PHP 8.x property initialization inside constructor (supports DB_SERVER / DB_HOST, DB_USERNAME / DB_USER, DB_PASSWORD / DB_PASS)
        $this->host = defined('DB_SERVER') ? DB_SERVER : (getenv('DB_SERVER') ?: (getenv('DB_HOST') ?: 'localhost'));
        $this->port = (int)(defined('DB_PORT') ? DB_PORT : (getenv('DB_PORT') ?: 3306));
        $this->username = defined('DB_USERNAME') ? DB_USERNAME : (getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: 'root'));
        $this->password = defined('DB_PASSWORD') ? DB_PASSWORD : (getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''));
        $this->database = defined('DB_NAME') ? DB_NAME : (getenv('DB_NAME') ?: 'company_website_db');
        
        $env_ssl = getenv('DB_SSL');
        if($env_ssl !== false){
            $this->ssl = filter_var($env_ssl, FILTER_VALIDATE_BOOLEAN);
        } else if(defined('DB_SSL')){
            $this->ssl = (bool)DB_SSL;
        } else {
            $this->ssl = ($this->host !== 'localhost' && $this->host !== '127.0.0.1');
        }

        // Reuse shared connection if already attempted in this request
        if(self::$connect_attempted){
            $this->conn = self::$shared_conn;
            $this->error = self::$shared_error;
            return;
        }

        $this->connect();
    }

    public function connect(){
        if(self::$connect_attempted){
            $this->conn = self::$shared_conn;
            $this->error = self::$shared_error;
            return $this->conn;
        }

        self::$connect_attempted = true;

        // Prefer Cloudflare D1 when all 3 CF credentials are provided
        if(!empty($this->cf_api_token) && !empty($this->cf_account_id) && !empty($this->cf_d1_database_id)){
            $d1 = new D1Connection($this->cf_account_id, $this->cf_d1_database_id, $this->cf_api_token);
            if($d1->ping()){
                $this->conn = $d1;
                self::$shared_conn = $d1;
                return $this->conn;
            } else {
                $this->error = $d1->error ?: 'Cloudflare D1 connection failed';
                $this->conn = false;
                self::$shared_conn = false;
                self::$shared_error = $this->error;
                return false;
            }
        }

        // Disable mysqli throwing unhandled exceptions in PHP 8.1+
        mysqli_report(MYSQLI_REPORT_OFF);

        $conn = mysqli_init();
        if(!$conn){
            $this->error = "mysqli_init failed";
            $this->conn = false;
            self::$shared_conn = false;
            self::$shared_error = $this->error;
            return false;
        }

        // Fast 4-second timeout to avoid page stalls if remote host is unreachable
        $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4);

        $passwords_to_try = [$this->password];
        // Auto-correct common font/OCR typo (digit 1 vs lowercase l in Aiven password)
        if (strpos($this->password, 'GL1TT8') !== false) {
            $passwords_to_try[] = str_replace('GL1TT8', 'GLlTT8', $this->password);
        }

        $connected = false;
        foreach ($passwords_to_try as $pwd) {
            try {
                if($this->ssl){
                    // Aiven Cloud MySQL SSL requirement (require_secure_transport=ON)
                    $conn->ssl_set(NULL, NULL, NULL, NULL, NULL);
                    $flags = MYSQLI_CLIENT_SSL;
                    $connected = @$conn->real_connect($this->host, $this->username, $pwd, $this->database, $this->port, NULL, $flags);
                } else {
                    $connected = @$conn->real_connect($this->host, $this->username, $pwd, $this->database, $this->port);
                }
                if ($connected) {
                    $this->password = $pwd;
                    break;
                }
            } catch (\Throwable $e) {
                $connected = false;
                $this->error = $e->getMessage();
            }
        }

        if(!$connected){
            if(!$this->error) {
                $this->error = mysqli_connect_error();
            }
            $this->conn = false;
            self::$shared_conn = false;
            self::$shared_error = $this->error;
            return false;
        }

        $this->conn = $conn;
        $this->conn->set_charset("utf8mb4");
        self::$shared_conn = $this->conn;
        return $this->conn;
    }

    public function __destruct(){
        // Do not close shared connection prematurely
    }
}
?>
