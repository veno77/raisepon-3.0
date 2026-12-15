<?php
include_once("db_connect_class.php");
class olt {
	private $olt_id;
	private $name;
	public $olt_model;
	public $snmp_community_ro;
	public $olt_ip_address;
	public $olt_old_ip;
	public $snmp_community_rw;
	public $backup_id;
	private $submit;
	public $type;
	
	function __construct() {
		if (!empty($_SERVER["REQUEST_METHOD"])) {
			if ($_SERVER["REQUEST_METHOD"] == "POST") {
				$this->olt_id = isset($_POST['olt_id'])	? $this->test_input($_POST['olt_id']) : null;
				$this->name = isset($_POST['name'])	? $this->test_input($_POST['name']) : null;
				$this->olt_model = isset($_POST['olt_model'])	? $this->test_input($_POST['olt_model']) : null;
				$this->snmp_community_ro = isset($_POST['ro'])	? $this->test_input($_POST['ro']) : null;
				$this->olt_ip_address = isset($_POST['ip_address'])	? $this->test_input($_POST['ip_address']) : null;
				$this->olt_old_ip = isset($_POST['old_ip'])	? $this->test_input($_POST['old_ip']) : null;
				$this->snmp_community_rw = isset($_POST['rw']) ? $this->test_input($_POST['rw']) : null;
				$this->backup_id = isset($_POST['backup_id']) ? $this->test_input($_POST['backup_id']) : null;
				$this->type = isset($_POST['type']) ? $this->test_input($_POST['type']) : null;				
				$this->submit = isset($_POST['SUBMIT'])	? $this->test_input($_POST['SUBMIT']) : null;
			}
			
			if ($_SERVER["REQUEST_METHOD"] == "GET") {
				$this->olt_id = isset($_GET['id'])	? $this->test_input($_GET['id']) : null;
			}
		}
	}
	
	function getSubmit() {
		return $this->submit;
	}
	function getOlt_id() {
		return $this->olt_id;
	}
	
	function getName() {
		return $this->name;
	}
	
	function getOlt_model() {
		return $this->olt_model;
	}
	
	function getSnmp_community_ro() {
		return $this->snmp_community_ro;
	}
	function getOlt_ip_address() {
		return $this->olt_ip_address;
	}
	function getOlt_old_ip() {
		return $this->olt_old_ip;
	}
	function getSnmp_community_rw() {
		return $this->snmp_community_rw;
	}
	function getBackup_id() {
		return $this->backup_id;
	}
	function setBackup_id($backup_id) {
		$this->backup_id = $backup_id;
	}
	function create_olt() {
		// CHECK IP ADDRESS for DUPLICATES
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT 1 FROM OLT WHERE IP_ADDRESS = INET_ATON(:ip) LIMIT 1');
			$stmt->execute(array(':ip' => $this->olt_ip_address));
		} catch (PDOException $e) {
			error_log('OLT duplicate check failed: ' . $e->getMessage());
			return 'Unable to validate OLT configuration.';
		}
		if ($stmt->fetchColumn()) {
			return 'ERROR! DUPLICATE IP ADDRESS!';
		}
		$backup_id = !empty($this->backup_id) ? $this->backup_id : null;
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('INSERT INTO OLT (NAME, MODEL, IP_ADDRESS, RO, RW, BACKUP_ID) VALUES (:name, :model, INET_ATON(:ip), :ro, :rw, :backup_id)');
			$stmt->execute(array(':name' => $this->name, ':model' => $this->olt_model, ':ip' => $this->olt_ip_address, ':ro' => $this->snmp_community_ro, ':rw' => $this->snmp_community_rw, ':backup_id' => $backup_id));
		} catch (PDOException $e) {
			error_log('OLT creation failed: ' . $e->getMessage());
			return 'Unable to create OLT.';
		}
		//CREATE RRD
		/*
		foreach (range(1, 18) as $port_number) {
	        $rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $this->olt_ip_address . "_" . $port_number . "_traffic.rrd";
	        $opts = array( "--step", "300", "--start", 0,
	           "DS:input:DERIVE:600:0:U",
	           "DS:output:DERIVE:600:0:U",
	           "RRA:AVERAGE:0.5:1:600",
	           "RRA:AVERAGE:0.5:6:700",
	           "RRA:AVERAGE:0.5:24:775",
	           "RRA:AVERAGE:0.5:288:797",
	           "RRA:MAX:0.5:1:600",
	           "RRA:MAX:0.5:6:700",
	           "RRA:MAX:0.5:24:775",
	           "RRA:MAX:0.5:288:797"
	        );
			$ret = rrd_create($rrd_name, $opts);
			if( $ret == 0 ){
				$err = rrd_error();
				return $err;
			}
			$rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $this->olt_ip_address . "_" . $port_number . "_broadcast.rrd";
	        $opts = array( "--step", "300", "--start", 0,
	           "DS:input:DERIVE:600:0:U",
	           "DS:output:DERIVE:600:0:U",
	           "RRA:AVERAGE:0.5:1:600",
	           "RRA:AVERAGE:0.5:6:700",
	           "RRA:AVERAGE:0.5:24:775",
	           "RRA:AVERAGE:0.5:288:797",
	           "RRA:MAX:0.5:1:600",
	           "RRA:MAX:0.5:6:700",
	           "RRA:MAX:0.5:24:775",
	           "RRA:MAX:0.5:288:797"
	        );
	        $ret = rrd_create($rrd_name, $opts);
		
			if( $ret == 0 ){
				$err = rrd_error();
				return $err;
			}	
		}
		*/
	}
	 
	
	function edit_olt() {
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT 1 FROM OLT WHERE ID = :id');
			$stmt->execute(array(':id' => $this->olt_id));
		} catch (PDOException $e) {
			error_log('OLT existence check failed: ' . $e->getMessage());
			return 'Unable to validate OLT configuration.';
		}
		if (!$stmt->fetchColumn()) {
			return 'OLT not found.';
		}

		// CHECK IP ADDRESS for DUPLICATES
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT 1 FROM OLT WHERE IP_ADDRESS = INET_ATON(:ip) AND ID <> :id LIMIT 1');
			$stmt->execute(array(':ip' => $this->olt_ip_address, ':id' => $this->olt_id));
		} catch (PDOException $e) {
			error_log('OLT duplicate check failed: ' . $e->getMessage());
			return 'Unable to validate OLT configuration.';
		}
		if ($stmt->fetchColumn()) {
			return 'ERROR! DUPLICATE IP ADDRESS!';
		}
		
		$backup_id = !empty($this->backup_id) ? $this->backup_id : null;
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('UPDATE OLT SET NAME = :name, MODEL = :model, IP_ADDRESS = INET_ATON(:ip), RO = :ro, RW = :rw, BACKUP_ID = :backup_id WHERE ID = :id');
			$stmt->execute(array(':name' => $this->name, ':model' => $this->olt_model, ':ip' => $this->olt_ip_address, ':ro' => $this->snmp_community_ro, ':rw' => $this->snmp_community_rw, ':backup_id' => $backup_id, ':id' => $this->olt_id));
		} catch (PDOException $e) {
			error_log('OLT update failed: ' . $e->getMessage());
			return 'Unable to update OLT.';
		}
		
		//CREATE RRD
		/*
		if ($this->olt_old_ip != $this->olt_ip_address) {
			foreach (range(1, 18) as $port_number) {
				$old_rrd_file = dirname(dirname(__FILE__)) . "/rrd/" . $this->olt_old_ip . "_" . $port_number . "_traffic.rrd";
				unlink($old_rrd_file);
				$rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $this->olt_ip_address . "_" . $port_number . "_traffic.rrd";
				$opts = array( "--step", "300", "--start", 0,
					"DS:input:DERIVE:600:0:U",
					"DS:output:DERIVE:600:0:U",
					"RRA:AVERAGE:0.5:1:600",
					"RRA:AVERAGE:0.5:6:700",
					"RRA:AVERAGE:0.5:24:775",
					"RRA:AVERAGE:0.5:288:797",
					"RRA:MAX:0.5:1:600",
					"RRA:MAX:0.5:6:700",
					"RRA:MAX:0.5:24:775",
					"RRA:MAX:0.5:288:797"
				);
				$ret = rrd_create($rrd_name, $opts);
				if( $ret == 0 ) {
					$err = rrd_error();
					return $err;
				}    
				$old_rrd_file = dirname(dirname(__FILE__)) . "/rrd/" . $this->olt_old_ip . "_" . $port_number . "_broadcast.rrd";
				unlink($old_rrd_file);
				$rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $this->olt_ip_address . "_" . $port_number . "_broadcast.rrd";
				$opts = array( "--step", "300", "--start", 0,
					"DS:input:DERIVE:600:0:U",
					"DS:output:DERIVE:600:0:U",
					"RRA:AVERAGE:0.5:1:600",
					"RRA:AVERAGE:0.5:6:700",
					"RRA:AVERAGE:0.5:24:775",
					"RRA:AVERAGE:0.5:288:797",
					"RRA:MAX:0.5:1:600",
					"RRA:MAX:0.5:6:700",
					"RRA:MAX:0.5:24:775",
					"RRA:MAX:0.5:288:797"
				);
				$ret = rrd_create($rrd_name, $opts);

				if( $ret == 0 ) {
					$err = rrd_error();
					return $err;
				}    
			}
		}
		*/
	}
	
	function delete_olt() {
		// CHECK IF ONU IS ASSIGNED TO ANY CUSTOMER
		$conn = null;
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT 1 FROM CUSTOMERS WHERE OLT = :id LIMIT 1');
			$stmt->execute(array(':id' => $this->olt_id));
		} catch (PDOException $e) {
			error_log('OLT customer-assignment check failed: ' . $e->getMessage());
			return 'Unable to verify OLT assignments.';
		}
		if ($stmt->fetchColumn()) {
			return 'ERROR: OLT is assigned to customers. Remove those assignments first.';
		}

		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT INET_NTOA(IP_ADDRESS) FROM OLT WHERE ID = :id');
			$stmt->execute(array(':id' => $this->olt_id));
			$oldIp = $stmt->fetchColumn();
			if ($oldIp === false) {
				return 'OLT not found.';
			}

			$conn->db->beginTransaction();
			$stmt = $conn->db->prepare('DELETE FROM PON WHERE OLT = :id');
			$stmt->execute(array(':id' => $this->olt_id));
			$stmt = $conn->db->prepare('DELETE FROM OLT WHERE ID = :id');
			$stmt->execute(array(':id' => $this->olt_id));
			$conn->db->commit();
		} catch (PDOException $e) {
			if ($conn !== null && $conn->db->inTransaction()) {
				$conn->db->rollBack();
			}
			error_log('OLT deletion failed: ' . $e->getMessage());
			return 'Unable to delete OLT.';
		}
		
		//DELETE RRD files
		foreach (range(1, 18) as $port_number) {
			$old_rrd_file = dirname(dirname(__FILE__)) . "/rrd/" . $oldIp . "_" . $port_number . "_traffic.rrd";
			if (is_file($old_rrd_file) && !unlink($old_rrd_file)) {
				error_log('Unable to delete OLT RRD file: ' . $old_rrd_file);
			}
			$old_rrd_file = dirname(dirname(__FILE__)) . "/rrd/" . $oldIp . "_" . $port_number . "_broadcast.rrd";
			if (is_file($old_rrd_file) && !unlink($old_rrd_file)) {
				error_log('Unable to delete OLT RRD file: ' . $old_rrd_file);
			}
		}
	}
	
	function build_table_olt() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT OLT.ID, OLT.NAME, OLT.MODEL, INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO, OLT.RW, OLT_MODEL.NAME AS OLT_NAME, OLT_MODEL.TYPE AS TYPE, OLT.BACKUP_ID, BACKUP.NAME AS BACKUP_NAME, OLT_STATUS_CACHE.STATUS AS CACHED_STATUS, OLT_STATUS_CACHE.TEMPERATURE AS CACHED_TEMPERATURE, OLT_STATUS_CACHE.CPU_LOAD AS CACHED_CPU_LOAD, OLT_STATUS_CACHE.UPTIME_TICKS AS CACHED_UPTIME_TICKS, OLT_STATUS_CACHE.POLLED_AT AS STATUS_POLLED_AT FROM OLT LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID LEFT JOIN BACKUP ON OLT.BACKUP_ID = BACKUP.ID LEFT JOIN OLT_STATUS_CACHE ON OLT.ID = OLT_STATUS_CACHE.OLT_ID");
		} catch (PDOException $e) {
			$error =  "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
			
	} 
	
	
	function get_data_olt() {
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT OLT.ID, OLT.NAME AS NAME, OLT.NAME AS OLT_NAME, OLT.MODEL, INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO AS RO, OLT.RW AS RW, OLT.BACKUP_ID, OLT_MODEL.TYPE AS TYPE, OLT_MODEL.NAME AS OLT_MODEL_NAME, BACKUP_STATUS.DATE, BACKUP_STATUS.REASON FROM OLT LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID LEFT JOIN BACKUP_STATUS ON OLT.ID = BACKUP_STATUS.OLT WHERE OLT.ID = :id');
			$stmt->execute(array(':id' => $this->olt_id));
			$result = $stmt;
		} catch (PDOException $e) {
			error_log('OLT detail query failed: ' . $e->getMessage());
			return array();
		}
		$found = false;
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$found = true;
			$this->olt_id =  $row["ID"];
			$this->name = $row["NAME"];
			$this->olt_ip_address = $row["IP_ADDRESS"];
			$this->snmp_community_ro = $row["RO"];
			$this->snmp_community_rw = $row["RW"];
			$this->olt_model = $row["MODEL"];
			$this->backup_id = $row["BACKUP_ID"];
			$this->type = $row["TYPE"];
		}
		return $found;
	}
	function get_data_backup() {
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT ID, NAME, INET_NTOA(IP_ADDRESS) AS IP_ADDRESS, USERNAME, PASSWORD, DIRECTORY FROM BACKUP WHERE ID = :id');
			$stmt->execute(array(':id' => $this->backup_id));
			$result = $stmt;
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;	
	}
	function get_Olt_model() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT * from OLT_MODEL");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
	}
	function get_Backup() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT * from BACKUP");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
	}
	function save_olt() {
		if (!$this->get_data_olt()) {
			return 'OLT not found.';
		}
		$timeout = 5000000;
		$retries = 2;
		if ($this->type == "XGSPON"){
			$save_oid = '1.3.6.1.4.1.8886.2.1.1.34.0';
			$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $this->snmp_community_rw, $timeout, $retries);
			$success = $session->set($save_oid, 'i', '1');
		}else{
			$save_oid = '1.3.6.1.4.1.8886.1.2.1.1.0';
			$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $this->snmp_community_rw, $timeout, $retries);
			$success = $session->set($save_oid, 'i', '2');
		}
		$error = $session->getError();
		if ($success === false || $error) {
			$error = $error ?: 'No successful response.';
			return 'Unable to confirm OLT configuration save: ' . $error .
				' The save may have completed; verify the OLT before retrying.';
		}
	}
	function test_input($data) {
		return is_scalar($data) ? trim((string) $data) : null;
	}
	function backup_status($olt_id, $reason) {
		try {
			$conn = db_connect::getInstance();
			$stmt = $conn->db->prepare('SELECT 1 FROM BACKUP_STATUS WHERE OLT = :olt LIMIT 1');
			$stmt->execute(array(':olt' => $olt_id));
			if ($stmt->fetchColumn()) {
				$stmt = $conn->db->prepare('UPDATE BACKUP_STATUS SET DATE = NOW(), REASON = :reason WHERE OLT = :olt');
			} else {
				$stmt = $conn->db->prepare('INSERT INTO BACKUP_STATUS (OLT, DATE, REASON) VALUES (:olt, NOW(), :reason)');
			}
			$stmt->execute(array(':olt' => $olt_id, ':reason' => $reason));
		} catch (PDOException $e) {
			error_log('OLT backup status update failed: ' . $e->getMessage());
			return 'Unable to update OLT backup status.';
		}
	}
	

}




?>
