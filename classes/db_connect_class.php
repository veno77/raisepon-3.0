<?php
require_once dirname(__DIR__) . '/config.php';

class db_connect {
	private static $configuration;
	public $db;
	private static $instance;
	private function __construct() {
		try {
			self::$configuration = raisepon_config();
			$dsn = 'mysql:host=' . self::$configuration['db_host'] . ';dbname=' . self::$configuration['db_name'] . ';charset=utf8mb4';
			$this->db = new PDO($dsn, self::$configuration['db_user'], self::$configuration['db_password'], array(
				PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_EMULATE_PREPARES => false,
			));
		} catch (Throwable $e) {
			error_log('Raisepon database initialization failed: ' . $e->getMessage());
			http_response_code(500);
			echo 'Application configuration or database connection error.';
			exit;
		}
		
	}
	
	 public static function getInstance()
    {
        if (!isset(self::$instance))
        {
            $object = __CLASS__;
            self::$instance = new $object;
        }
        return self::$instance;
    }
	
	public static function getUsername() {
		$config = self::$configuration ?: raisepon_config();
		return $config['db_user'];
	}
	public static function getPassword() {
		$config = self::$configuration ?: raisepon_config();
		return $config['db_password'];
	}
}


?>
