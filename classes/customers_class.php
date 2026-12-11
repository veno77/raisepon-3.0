<?php
include_once("db_connect_class.php");
include_once("snmp_class.php");
require_once __DIR__ . '/onu_inventory.php';
class customers {
	private $customers_id;
	private $name;
	private $sn;
	private $address;
	private $phone_number;
	private $ports;
	private $old_ports;
	private $service;
	private $old_service;
	private $olt;
	private $old_olt;
	private $pon_port;
	private $old_pon_port;
	private $old_pon_onu_id;
	private $line_profile;
	private $service_profile;
	private $submit;
	private $big_onu_id;
	private $old_big_onu_id;
	private $olt_ip_address;
	private $old_olt_ip_address;
	private $pon_onu_id;
	private $pon_type;
	private $auto;
	private $state;
	private $old_state;
	private $state_rf;
	private $netmask;
	private $gateway;
	private $vlan;
	private $onu_ip_address;
	private $old_onu_ip_address;
	private $page;
	private $olt_id;
	private $customer_id;
	private $rf_state;
	private $repair_onu = false;
	private $reapply_service = false;
	private $require_olt_onu_id = false;
	private $service_update_status = null;
	private $db;

	function __construct() {
		$this->db = db_connect::getInstance()->db;
		if (!empty($_SERVER["REQUEST_METHOD"])) {
			if ($_SERVER["REQUEST_METHOD"] == "POST") {
				$this->customers_id = !empty($_POST['customers_id'])	? $this->test_input($_POST['customers_id']) : null;
				$this->name = !empty($_POST['name'])	? $this->test_input($_POST['name']) : null;
				$this->sn = !empty($_POST['sn'])	? $this->test_input($_POST['sn']) : null;
				$this->address = !empty($_POST['address'])	? $this->test_input($_POST['address']) : null;
				$this->phone_number = !empty($_POST['phone_number']) ? $this->test_input($_POST['phone_number']) : null;
				$this->old_ports = !empty($_POST['old_ports'])	? $this->test_input($_POST['old_ports']) : null;
				$this->service = !empty($_POST['service']) ? $this->test_input($_POST['service']) : null;
				$this->olt = !empty($_POST['olt']) ? $this->test_input($_POST['olt']) : null;
				$this->old_olt = !empty($_POST['old_olt']) ? $this->test_input($_POST['old_olt']) : null;
				$this->pon_port = !empty($_POST['pon_port']) ? $this->test_input($_POST['pon_port']) : null;
				$this->old_pon_port = !empty($_POST['old_pon_port']) ? $this->test_input($_POST['old_pon_port']) : null;
				$this->old_pon_onu_id = isset($_POST['old_pon_onu_id']) && $_POST['old_pon_onu_id'] !== '' ? $this->test_input($_POST['old_pon_onu_id']) : null;
				$this->line_profile = !empty($_POST['line_profile']) ? $this->test_input($_POST['line_profile']) : null;
				$this->service_profile = !empty($_POST['service_profile']) ? $this->test_input($_POST['service_profile']) : null;
				$this->auto = !empty($_POST['auto']) ? $this->test_input($_POST['auto']) : "NO";
				$this->state = !empty($_POST['state']) ? $this->test_input($_POST['state']) : "NO";
				$this->state_rf = !empty($_POST['state_rf']) ? $this->test_input($_POST['state_rf']) : null;
				$this->submit = !empty($_POST['SUBMIT'])	? $this->test_input($_POST['SUBMIT']) : null;
				$this->netmask = !empty($_POST['netmask']) ? $this->test_input($_POST['netmask']) : null;
				$this->gateway = !empty($_POST['gateway']) ? $this->test_input($_POST['gateway']) : null;
				$this->vlan = !empty($_POST['vlan']) ? $this->test_input($_POST['vlan']) : null;
				$this->onu_ip_address = !empty($_POST['onu_ip_address']) ? $this->test_input($_POST['onu_ip_address']) : null;
				$this->old_onu_ip_address = !empty($_POST['old_onu_ip_address']) ? $this->test_input($_POST['old_onu_ip_address']) : null;
				$this->page = !empty($_POST['page']) ? $this->test_input($_POST['page']) : null;
				$this->old_state = !empty($_POST['old_state']) ? $this->test_input($_POST['old_state']) : "NO";
				$this->repair_onu = isset($_POST['repair_onu']) && $_POST['repair_onu'] === 'YES';
				$this->reapply_service = isset($_POST['reapply_service']) && $_POST['reapply_service'] === 'YES';

			}
		
			if ($_SERVER["REQUEST_METHOD"] == "GET") {
				$this->olt_id = !empty($_GET['id'])	? $this->test_input($_GET['id']) : null;
			}
		}
	}

	/** Execute a parameterized query using the shared connection. */
	private function execute($sql, array $params = array()) {
		$stmt = $this->db->prepare($sql);
		$stmt->execute($params);
		return $stmt;
	}

	private function serialExists($sn, $excludeId = null) {
		$sql = 'SELECT 1 FROM CUSTOMERS WHERE SN = :sn';
		$params = array(':sn' => $sn);
		if ($excludeId !== null) {
			$sql .= ' AND ID <> :id';
			$params[':id'] = $excludeId;
		}
		return (bool) $this->execute($sql, $params)->fetchColumn();
	}
	function getOnu_ip_address() {
		return $this->onu_ip_address;
	}
	function getSubmit() {
		return $this->submit;
	}
	
	function setSubmit($submit) {
		$this->submit = $submit;
	}
	
	function getCustomers_id() {
		return $this->customers_id;
	}
	
	function setCustomer_id($customers_id) {
		$this->customers_id = $customers_id;
	}
	
		
	function getPon_type() {
		return $this->pon_type;
	}
	function getService() {
		return $this->service;
	}
	function setService($service) {
		$this->service = $service;
	}
	function getService_update_status() {
		return $this->service_update_status;
	}
	function getOldservice() {
		return $this->old_service;
	}
	function getName() {
		return $this->name;
	}
	function setName($name) {
		$this->name = $name;
	}
	function getSn() {
		return $this->sn;
	}
	function setSn($sn) {
		$this->sn = $sn;
	}
	function getAddress() {
		return $this->address;
	}
	function setAddress($address) {
		$this->address = $address;
	}
	function getPhoneNumber() {
		return $this->phone_number;
	}
	function setPhoneNumber($phone_number) {
		$this->phone_number = $phone_number;
	}
	function getOld_ports() {
		return $this->old_ports;
	}
	function getOld_state() {
		return $this->old_state;
	}
	function getOlt() {
		return $this->olt;
	} 
	function setOlt($olt) {
		$this->olt = $olt;
	}
	function getOld_olt() {
		return $this->old_olt;
	}
	function setOld_olt($old_olt) {
		$this->old_olt = $old_olt;
	}
	function getPon_port() {
		return $this->pon_port;
	}
	function setPon_port($pon_port) {
		$this->pon_port = $pon_port;
	}
	function getOld_pon_port() {
		return $this->old_pon_port;
	}
	function setOld_pon_port($old_pon_port) {
		$this->old_pon_port = $old_pon_port;
	}
	function getOld_pon_onu_id() {
		return $this->old_pon_onu_id;
	}
	function getAuto() {
		return $this->auto;
	}
	function setAuto($auto) {
		$this->auto = $auto;
	}
	function getState() {
		return $this->state;
	}
	function setState($state) {
		$this->state = $state;
	}
	function require_olt_onu_id() {
		$this->require_olt_onu_id = true;
	}
	function prepare_automatic_repair($slot, $port) {
		$this->repair_onu = false;
		if (!isset($this->old_pon_onu_id) || !ctype_digit((string) $this->old_pon_onu_id)
			|| (int) $this->old_pon_onu_id < 1 || (int) $this->old_pon_onu_id > 65535) {
			return 'The existing ONU ID is missing; reconcile the customer before retrying.';
		}
		try {
			$location = $this->execute(
				'SELECT INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO, CARDS_MODEL.PON_TYPE
				 FROM OLT JOIN PON ON PON.OLT = OLT.ID
				 JOIN CARDS_MODEL ON CARDS_MODEL.ID = PON.CARDS_MODEL_ID
				 WHERE OLT.ID = :olt AND PON.ID = :pon',
				array(':olt' => $this->olt, ':pon' => $this->pon_port)
			)->fetch(PDO::FETCH_ASSOC);
			if (!$location) {
				return 'The PON configuration is incomplete.';
			}
			$type = $location['PON_TYPE'];
			if (!in_array($type, array('EPON', 'GPON', 'XGSPON'), true)
				|| (int) $this->old_pon_onu_id > ($type === 'EPON' ? 64 : 128)) {
				return 'The existing ONU ID or PON type is invalid.';
			}
			if ($this->execute('SELECT 1 FROM CUSTOMERS WHERE OLT = :olt AND PON_PORT = :pon AND PON_ONU_ID = :onu AND ID <> :customer',
				array(':olt' => $this->olt, ':pon' => $this->pon_port, ':onu' => $this->old_pon_onu_id, ':customer' => $this->customers_id))->fetchColumn()) {
				return 'The existing ONU ID is assigned to another customer.';
			}
			$snapshot = inventory_scan_olt($location['IP_ADDRESS'], $location['RO'], array($location['PON_TYPE']));
			$index = $this->type2id($slot, $port, $this->old_pon_onu_id);
			if (isset($snapshot[$location['PON_TYPE']][$index])) {
				return 'The existing ONU ID is occupied on the OLT; reconcile it before retrying.';
			}
			$oids = new snmp_oid();
			$keys = array('EPON' => 'rcEponPONPortMinOnuIndex', 'GPON' => 'rcGponPONPortMinOnuIndex', 'XGSPON' => 'gponPortMinOnuIndex');
			$ponIndex = $type === 'XGSPON' ? $this->type3ponid($slot, $port) : $this->type2ponid($slot, $port);
			$session = new SNMP(SNMP::VERSION_2C, $location['IP_ADDRESS'], $location['RO'], 2000000, 1);
			try {
				$session->valueretrieval = SNMP_VALUE_LIBRARY;
				$session->quick_print = false;
				$free = @$session->get($oids->get_pon_oid($keys[$type], $type) . '.' . $ponIndex);
				if ($free === false || $session->getError()
					|| !preg_match('/^(?:INTEGER:\\s*)?([0-9]+)$/', trim($free), $match)
					|| (int) $match[1] !== (int) $this->old_pon_onu_id) {
					return 'The OLT did not confirm the existing ONU ID as its next free ID.';
				}
			} finally {
				$session->close();
			}
			$this->repair_onu = true;
		} catch (PDOException $e) {
			return 'Unable to load the PON configuration: ' . $e->getMessage();
		} catch (RuntimeException $e) {
			return 'Unable to verify the existing ONU ID: ' . $e->getMessage();
		} catch (SNMPException $e) {
			return 'Unable to verify the existing ONU ID: ' . $e->getMessage();
		}
		return null;
	}
	function getState_rf() {
		return $this->state_rf;
	}
	function setState_rf($state_rf) {
		$this->state_rf = $state_rf;
	}
	function getOld_onu_ip_address() {
		return $this->old_onu_ip_address;
	}
	function getPage() {
		return $this->page;
	}
	function add_customer() {
		$pon_onu_id = $this->find_next_onu_id();
		if (!empty($this->olt)) {
			//FIND FREE IP if DEFINED IP_POOL to OLT
			try {
				$conn = db_connect::getInstance();
				$result = $conn->db->query("SELECT IP_POOL_ID from OLT_IP_POOLS where OLT_ID='$this->olt' AND SERVICE_ID = '$this->service'");
			} catch (PDOException $e) {
				$error = "Connection 1 Failed:" . $e->getMessage() . "\n";
				return $error;
			}
			if ($result->rowCount() == 0){
				try {
					$conn = db_connect::getInstance();
					$result = $conn->db->query("SELECT IP_POOL_ID from OLT_IP_POOLS where OLT_ID='$this->olt' AND SERVICE_ID IS NULL");
				} catch (PDOException $e) {
					$error = "Connection 1 Failed:" . $e->getMessage() . "\n";
					return $error;
				}
			}
			
			if ($result->rowCount() == 0){
				$this->onu_ip_address = "NULL";
			}else{
				while ($row = $result->fetch(PDO::FETCH_ASSOC)) {				
					$ip_pool_id = $row['IP_POOL_ID'];
					$this->find_free_ip($ip_pool_id);
				} 
			}
		} else {
			$this->onu_ip_address = "NULL";
		}
		// CHECK Serial Number for duplicates
		if ($this->serialExists($this->sn)) {
			return "DUPLICATE SERIAL NUMBER";
		}
		//ADD CUSTOMER IN DATABASE
		if (!empty($this->phone_number)) {
			$phone_number = "'" . $this->phone_number . "'";
		}else{
			$phone_number = "NULL";
		}
		if (!empty($this->service)) {
			$service = "'" . $this->service . "'";
		}else{
			$service = "NULL";
			$this->onu_ip_address = "NULL";
		}
		if (!empty($this->olt)) {
			$olt = "'" . $this->olt . "'";
		}else{
			$olt = "NULL";
		}
		if (!empty($this->pon_port)) {
			$pon_port = "'" . $this->pon_port . "'";
		}else{
			$pon_port = "NULL";
		}
		if (!empty($this->pon_port)) {
			$pon_port = "'" . $this->pon_port . "'";
		}else{
			$pon_port = "NULL";
		}
		if (!empty($this->state_rf)) {
			$state_rf = "'" . $this->state_rf . "'";
		}else{
			$state_rf = "NULL";
		}
		
		if($this->onu_ip_address != "NULL") {
			$onu_ip_address = "'" . $this->onu_ip_address . "'";
		} else {
			$onu_ip_address = $this->onu_ip_address;
		}
		
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("INSERT INTO CUSTOMERS (NAME, ADDRESS, PHONE_NUMBER, OLT, PON_PORT, PON_ONU_ID, SERVICE, SN, IP_ADDRESS, AUTO, STATE, STATE_RF) VALUES ('$this->name', '$this->address', $phone_number, $olt, $pon_port, $pon_onu_id, $service, '$this->sn', $onu_ip_address, '$this->auto', '$this->state', $state_rf)");
		} catch (PDOException $e) {
			$error = "Connection 4 Failed: " . $e->getMessage() . "\n";
			return $error;
		}

		//ADD_ONU_VIA_SNMP
		if (!empty($this->olt) && !empty($this->pon_port)) {
			$error = $this->add_onu_via_snmp($this->sn);
			if (!empty($error)) {
				return $error;
			}
			//SET NAME
			$error = $this->set_name();
			if (!empty($error)) {
				return $error;
			}
			//CREATE RRD
			//TRAFFIC RRD
			$error = $this->onu_traffic_rrd();
			if (!empty($error)) {
				return $error;
			}
			//ONU ETH PORTS RRD
			$error = $this->onu_eth_ports_rrd();
			if (!empty($error)) {
				return $error;
			}
			
			// ONU POWER RRD
			$error = $this->onu_power_rrd(); 
			if (!empty($error)) {
				return $error;
			}
		}
	}
	 
	
	private function check_service_reprovision($current) {
		if (!empty($this->service)) {
			if (!ctype_digit((string) $this->service)) {
				return 'Invalid service ID.';
			}
			try {
				$profiles = $this->execute(
					'SELECT LINE_PROFILE.LINE_PROFILE_ID, SERVICE_PROFILE.SERVICE_PROFILE_ID
					 FROM SERVICES JOIN LINE_PROFILE ON LINE_PROFILE.ID = SERVICES.LINE_PROFILE_ID
					 JOIN SERVICE_PROFILE ON SERVICE_PROFILE.ID = SERVICES.SERVICE_PROFILE_ID
					 WHERE SERVICES.ID = :id',
					array(':id' => $this->service)
				)->fetch(PDO::FETCH_ASSOC);
			} catch (PDOException $e) {
				error_log('Unable to load service profiles: ' . $e->getMessage());
				return 'Unable to load the selected service profiles.';
			}
			if (!$profiles || !ctype_digit((string) $profiles['LINE_PROFILE_ID']) || !ctype_digit((string) $profiles['SERVICE_PROFILE_ID'])) {
				return 'The selected service does not have valid OLT profiles.';
			}
		}
		try {
			$location = $this->execute(
				'SELECT INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO, OLT.RW,
						PON.SLOT_ID, PON.PORT_ID, CARDS_MODEL.PON_TYPE
				 FROM OLT JOIN PON ON PON.OLT = OLT.ID
				 JOIN CARDS_MODEL ON CARDS_MODEL.ID = PON.CARDS_MODEL_ID
				 WHERE OLT.ID = :olt AND PON.ID = :pon',
				array(':olt' => $current['OLT'], ':pon' => $current['PON_PORT'])
			)->fetch(PDO::FETCH_ASSOC);
		} catch (PDOException $e) {
			error_log('Unable to load ONU location: ' . $e->getMessage());
			return 'Unable to load the ONU location.';
		}
		if (!$location || empty($location['IP_ADDRESS']) || empty($location['RO']) || empty($location['RW'])
			|| !in_array($location['PON_TYPE'], array('GPON', 'EPON', 'XGSPON'), true)) {
			return 'ONU or OLT configuration is incomplete.';
		}
		if ($location['PON_TYPE'] === 'XGSPON' && $this->state !== 'YES') {
			return 'Cannot safely reapply service to a disabled XGSPON ONU: its disabled state cannot be restored using the configured OID.';
		}
		$slot = filter_var($location['SLOT_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 31)));
		$port = filter_var($location['PORT_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 63)));
		$onuId = filter_var($current['PON_ONU_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 65535)));
		$expected = inventory_identity($current['SN'], $location['PON_TYPE']);
		if (!isset($current['PON_ONU_ID']) || $slot === false || $port === false || $onuId === false || $expected === null || !class_exists('SNMP')) {
			return 'Cannot verify the ONU location or serial before reprovisioning.';
		}
		$snmp = new snmp_oid();
		$oid = $snmp->get_pon_oid('onu_sn_oid', $location['PON_TYPE']) . '.' . $this->type2id($slot, $port, $onuId);
		try {
			$session = new SNMP(SNMP::VERSION_2C, $location['IP_ADDRESS'], $location['RO'], 2000000, 1);
			try {
				$session->valueretrieval = SNMP_VALUE_LIBRARY;
				$session->quick_print = false;
				$value = @$session->get($oid);
				if ($value === false || $session->getError()) {
					return 'Unable to verify the ONU on the OLT; no changes were made.';
				}
			} finally {
				$session->close();
			}
			try {
				$actual = inventory_snmp_identity($value, $location['PON_TYPE']);
			} catch (RuntimeException $e) {
				return 'The OLT returned an invalid ONU serial; no changes were made.';
			}
			if ($actual !== $expected) {
				return 'The OLT ONU serial does not match the database; no changes were made.';
			}
		} catch (SNMPException $e) {
			error_log('ONU service verification failed: ' . $e->getMessage());
			return 'Unable to verify the ONU on the OLT; no changes were made.';
		}
		return null;
	}

	function edit_customer() {
		if (!ctype_digit((string) $this->customers_id)) {
			return 'Invalid customer ID.';
		}
		try {
			$current = $this->execute('SELECT SERVICE, OLT, PON_PORT, PON_ONU_ID, SN FROM CUSTOMERS WHERE ID = :id', array(':id' => $this->customers_id))->fetch(PDO::FETCH_ASSOC);
		} catch (PDOException $e) {
			error_log('Unable to load customer before editing: ' . $e->getMessage());
			return 'Unable to load the customer.';
		}
		if (!$current) {
			return 'Customer not found.';
		}
		$serviceChanged = (string) $current['SERVICE'] !== (string) $this->service;
		$sameLocation = (string) $current['OLT'] === (string) $this->olt && (string) $current['PON_PORT'] === (string) $this->pon_port;
		$reprovisionService = ($serviceChanged || $this->reapply_service) && $sameLocation
			&& !empty($current['OLT']) && !empty($current['PON_PORT']) && !$this->repair_onu;
		if ($reprovisionService) {
			$error = $this->check_service_reprovision($current);
			if ($error !== null) {
				return $error;
			}
			$this->old_olt = $current['OLT'];
			$this->old_pon_port = $current['PON_PORT'];
			$this->old_pon_onu_id = $current['PON_ONU_ID'];
		}
		if ($this->olt == $this->old_olt && $this->pon_port == $this->old_pon_port) {
			if ($this->old_pon_onu_id !== null && $this->old_pon_onu_id !== '') {
				$pon_onu_id = $this->old_pon_onu_id ;
			}else{
				$pon_onu_id = "NULL";
			}
		} else {
			// FIND FREE ONU_ID
			$pon_onu_id = $this->find_next_onu_id($this->require_olt_onu_id);
			if (!ctype_digit((string) $pon_onu_id) && $pon_onu_id !== 'NULL') {
				return 'Unable to allocate an ONU ID: ' . $pon_onu_id;
			}
		}
		if (!empty($this->olt)) {
			//FIND FREE IP if DEFINED IP_POOL to OLT
			try {
				$conn = db_connect::getInstance();
				$result = $conn->db->query("SELECT IP_POOL_ID from OLT_IP_POOLS where OLT_ID='$this->olt' AND SERVICE_ID = '$this->service'");
			} catch (PDOException $e) {
				$error = "Connection 1 Failed:" . $e->getMessage() . "\n";
				return $error;
			}
			if ($result->rowCount() == 0){
				try {
					$conn = db_connect::getInstance();
					$result = $conn->db->query("SELECT IP_POOL_ID from OLT_IP_POOLS where OLT_ID='$this->olt' AND SERVICE_ID IS NULL");
				} catch (PDOException $e) {
					$error = "Connection 1 Failed:" . $e->getMessage() . "\n";
					return $error;
				}
			}
			
			if ($result->rowCount() == 0){
				$this->onu_ip_address = "NULL";
			}else{
				while ($row = $result->fetch(PDO::FETCH_ASSOC)) {		
					$ip_pool_id = $row['IP_POOL_ID'];
					$this->find_free_ip($ip_pool_id);
				} 
			}
		} else {
			$this->onu_ip_address = "NULL";
		}
		// CHECK Serial Number for duplicates
		if ($this->serialExists($this->sn, $this->customers_id)) {
			return "DUPLICATE SERIAL NUMBER";
		}
		// UPDATE CUSTOMER	
	
		if (!empty($this->phone_number)) {
			$phone_number = "'" . $this->phone_number . "'";
		}else{
			$phone_number = "NULL";
		}
		if (!empty($this->service)) {
			$service = "'" . $this->service . "'";
		}else{
			$service = "NULL";
			$this->onu_ip_address = "NULL";
		}
		if (!empty($this->olt)) {
			$olt = "'" . $this->olt . "'";
		}else{
			$olt = "NULL";
		}
		if (!empty($this->pon_port)) {
			$pon_port = "'" . $this->pon_port . "'";
		}else{
			$pon_port = "NULL";
		}
		if (!empty($this->state_rf)) {
			$state_rf = "'" . $this->state_rf . "'";
		}else{
			$state_rf = "NULL";
		}
		
		if($this->onu_ip_address != "NULL") {
			$onu_ip_address = "'" . $this->onu_ip_address . "'";
		} else {
			$onu_ip_address = $this->onu_ip_address;
		}
		
		if ($reprovisionService) {
			try {
				$this->db->beginTransaction();
				$locked = $this->execute('SELECT SERVICE, OLT, PON_PORT, PON_ONU_ID, SN FROM CUSTOMERS WHERE ID = :id FOR UPDATE', array(':id' => $this->customers_id))->fetch(PDO::FETCH_ASSOC);
				if ($locked !== $current) {
					$this->db->rollBack();
					return 'The customer changed during verification. Reload and try again.';
				}
			} catch (PDOException $e) {
				if ($this->db->inTransaction()) {
					$this->db->rollBack();
				}
				error_log('Unable to lock customer for service change: ' . $e->getMessage());
				return 'Unable to prepare the customer service change.';
			}
		}
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("UPDATE CUSTOMERS SET NAME = '$this->name', ADDRESS = '$this->address', PHONE_NUMBER = $phone_number, OLT = $olt, PON_PORT = $pon_port, PON_ONU_ID = $pon_onu_id, SN = '$this->sn', IP_ADDRESS = $onu_ip_address, SERVICE = $service, AUTO = '$this->auto', STATE = '$this->state', STATE_RF = $state_rf  where ID = '$this->customers_id'");
		} catch (PDOException $e) {
			if ($reprovisionService && $this->db->inTransaction()) {
				$this->db->rollBack();
			}
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;	
		}
		//CHANGE STATE
		if (!$reprovisionService && $this->old_state != $this->state) {
			$error = $this->set_state();
			if (!empty($error)) {
				if ($reprovisionService && $this->db->inTransaction()) {
					$this->db->rollBack();
				}
				return $error;
				try {
					$conn = db_connect::getInstance();
					$result = $conn->db->query("UPDATE CUSTOMERS SET STATE = '$this->old_state' where ID = '$this->customers_id'");
				} catch (PDOException $e) {
					$error = "Connection Failed:" . $e->getMessage() . "\n";
					return $error;	
				}
			}
		}
			
		// Recreate the ONU after a location change or an explicit illegal-ONU repair.
		$locationChanged = ($this->old_olt != $this->olt)
			|| ($this->old_pon_port != $this->pon_port);
		if ($reprovisionService) {
			try {
				$error = $this->delete_onu_via_snmp();
				if (!empty($error)) {
					$this->db->rollBack();
					return $error . ' The database edit was rolled back; check the ONU on the OLT before retrying.';
				}
				sleep(1);
				$error = $this->add_onu_via_snmp($this->sn);
				if (!empty($error)) {
					$this->db->rollBack();
					return $error . ' The database edit was rolled back, but the ONU may be absent or partially configured on the OLT.';
				}
				if ($this->pon_type === 'GPON') {
					$error = $this->set_state();
					if (!empty($error)) {
						$this->db->rollBack();
						return $error . ' The database edit was rolled back, but the ONU may be absent or partially configured on the OLT.';
					}
				}
				$this->db->commit();
			} catch (SNMPException $e) {
				if ($this->db->inTransaction()) {
					$this->db->rollBack();
				}
				error_log('ONU service reprovisioning failed: ' . $e->getMessage());
				return 'OLT communication failed. The database edit was rolled back, but the ONU may be absent or partially configured on the OLT.';
			} catch (PDOException $e) {
				if ($this->db->inTransaction()) {
					$this->db->rollBack();
				}
				error_log('ONU service reprovisioning database error: ' . $e->getMessage());
				return 'The database edit could not be completed. Check the ONU on the OLT before retrying.';
			} catch (Throwable $e) {
				if ($this->db->inTransaction()) {
					$this->db->rollBack();
				}
				error_log('Unexpected ONU service reprovisioning error: ' . $e->getMessage());
				return 'ONU service reprovisioning failed. Check the ONU on the OLT; it may be absent or partially configured.';
			}
			$this->service_update_status = empty($this->service)
				? 'ONU recreated on the OLT without supplying service profiles.'
				: 'ONU recreated on the OLT with the selected service profiles.';
		} elseif (($locationChanged || $this->repair_onu) && !empty($this->olt) && !empty($this->pon_port)) {
			if ($locationChanged && !empty($this->old_olt) && !empty($this->old_pon_port) && $this->old_pon_onu_id !== null && $this->old_pon_onu_id !== '') {
				$error = $this->delete_onu_via_snmp();
				if (!empty($error)) {
					return $error;
				}
			}
			
		//UNLINK OLD RRD
		//	array_map('unlink', glob(dirname(dirname(__FILE__)) . "/rrd/" . $this->sn . "*"));
			$error = $this->add_onu_via_snmp($this->sn);
			if (!empty($error)) {
				return $error;
			}
			if ($this->pon_type === 'GPON') {
				$error = $this->set_state();
				if (!empty($error)) {
					return $error;
				}
			}
			if ($serviceChanged) {
				$this->service_update_status = empty($this->service)
					? 'ONU recreated on the OLT without supplying service profiles.'
					: 'ONU recreated on the OLT with the selected service profiles.';
			}
		}
		if ($serviceChanged && !$this->service_update_status) {
			$this->service_update_status = 'Service saved in the database; no ONU was reprovisioned.';
		}
		//CHANGE NAME
		try {
			$error = $this->set_name();
		} catch (SNMPException $e) {
			error_log('ONU name update failed: ' . $e->getMessage());
			return ($this->service_update_status ? $this->service_update_status . ' ' : '') . 'Unable to update the ONU name on the OLT.';
		}
		if (!empty($error)) {
				return ($this->service_update_status ? $this->service_update_status . ' ' : '') . $error;
			}		
	}
	
	
	function delete_customer() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT ID, NAME, ADDRESS, PHONE_NUMBER, SN, OLT from CUSTOMERS where ID='$this->customers_id'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$id = $row["ID"];
			$name = $row["NAME"];
			$address = $row["ADDRESS"];
			$phone_number = $row["PHONE_NUMBER"];
			$sn = $row["SN"];
		}
		//DELETE CUSTOMER FROM DATABASE
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("DELETE FROM CUSTOMERS where ID='$this->customers_id'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("DELETE FROM ONU_RX_POWER where CUSTOMERS_ID='$this->customers_id'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		
		//DESTROY ONU in OLT
		
	
		$error = $this->delete_onu_via_snmp();
		if (!empty($error)) {
			return $error;
		}
		//DELETE RRD FILES
		array_map('unlink', glob(dirname(dirname(__FILE__)) . "/rrd/" . $this->sn . "*"));

	}
	
	function check_Sn($sn) {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT ID, SN from CUSTOMERS where SN = '$sn'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			if ($row["SN"])
			return $row["ID"];
		}
	}

	
	function build_table_olt() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT OLT.ID, OLT.NAME, OLT.MODEL, INET_NTOA(IP_ADDRESS) as IP_ADDRESS, RO, RW, OLT_MODEL.NAME as OLT_NAME,OLT_MODEL.TYPE as TYPE from OLT LEFT JOIN OLT_MODEL on OLT.MODEL = OLT_MODEL.ID");
		} catch (PDOException $e) {
			$error =  "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
			
	} 
	
	
	function get_data_customer() {
		$where = null;
		if (isset($this->customers_id)) 
			$where = array('CUSTOMERS.ID=:value', $this->customers_id);
		elseif (isset($this->sn)) 
			$where = array('CUSTOMERS.SN=:value', $this->sn);
		if ($where === null) {
			return null;
		}
		
		try {
			$result = $this->execute("SELECT CUSTOMERS.ID, CUSTOMERS.NAME, ADDRESS, PHONE_NUMBER, PON_ONU_ID, OLT, PON_PORT, SN, IP_ADDRESS, SERVICE, AUTO, STATE, STATE_RF, SERVICE_PROFILE.PORTS from CUSTOMERS LEFT JOIN SERVICES on CUSTOMERS.SERVICE=SERVICES.ID LEFT JOIN SERVICE_PROFILE on SERVICES.SERVICE_PROFILE_ID=SERVICE_PROFILE.ID where " . $where[0], array(':value' => $where[1]));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$this->customers_id = $row["ID"];
			$this->name = $row["NAME"];
			$this->address = $row["ADDRESS"];
			$this->phone_number = $row["PHONE_NUMBER"];
			$this->old_pon_onu_id = $row["PON_ONU_ID"];
			$this->old_olt = $row["OLT"];
			$this->old_pon_port = $row["PON_PORT"];
			$this->sn = $row["SN"];
			$this->old_service = $row["SERVICE"];
			$this->old_ports = $row["PORTS"];
			$this->auto = $row["AUTO"];
			$this->old_state = $row["STATE"];
			$this->service = $row["SERVICE"];
			$this->state_rf = $row["STATE_RF"];
			$this->old_onu_ip_address = $row["IP_ADDRESS"];
		}	
	}
	
	
	function get_data() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT CUSTOMERS.ID, CUSTOMERS.NAME, ADDRESS, PHONE_NUMBER, SN, SERVICE, AUTO, STATE, STATE_RF from CUSTOMERS");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		return $result;
		
	}
	
	function update_history($rsn, $cur_user_id) {
		// ADD DATETIME in HISTORY
		if ($rsn == "add") {
			$reason = "Added New Customer";
		} elseif ($rsn == "edit") {
			$reason = "Edit Customer";
		} elseif ($rsn == "reboot") {
			$reason = "Reboot ONU";
		} else {
			$reason = $rsn;
		}
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("INSERT INTO HISTORY (CUSTOMERS_ID, DATE, ACTION, SN, USER_ID) VALUES ('$this->customers_id', NOW(), '$reason', '$this->sn', '$cur_user_id')");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
	
	}
	function get_Olt_model($olt) {
		if (!empty($this->olt)) {
			$where = "WHERE ID =" . $this->olt;
		} elseif ($olt) {
			$where = "WHERE ID =" . $olt;
		}else{
			$where = "";
		}
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT ID, NAME from OLT " . $where);
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
	}
	function get_Olt_models() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT ID, NAME from OLT ");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
	}
	function get_Pon_port($olt, $slot, $port) {
		
		try {
			$result = $this->execute("SELECT PON.ID, CARDS_MODEL.PON_TYPE from PON LEFT JOIN CARDS_MODEL ON CARDS_MODEL.ID=PON.CARDS_MODEL_ID WHERE PON.OLT=:olt AND PON.SLOT_ID=:slot AND PON.PORT_ID=:port", array(':olt' => $olt, ':slot' => $slot, ':port' => $port));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
	}
	function check_Auto($sn) {
		try {
			$result = $this->execute("SELECT ID, AUTO from CUSTOMERS where SN = :sn", array(':sn' => $sn));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		
		$rows = $result->fetchAll();
		return $rows;
	}
	function has_pending_not_paid($sn) {
		try {
			return (bool) $this->execute('SELECT 1 FROM NOT_PAID WHERE SN = :sn', array(':sn' => $sn))->fetchColumn();
		} catch (PDOException $e) {
			return 'Unable to check NOT_PAID: ' . $e->getMessage();
		}
	}
	function get_Onu_models() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT * from ONU");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
	}
	
	
	
	function get_Pon_ports() {
		if (!isset($this->olt))
			$this->olt = $this->old_olt;
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT ID, NAME, SLOT_ID, PORT_ID from PON where OLT='$this->olt' order by SLOT_ID, PORT_ID");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;	
	}
	function get_Illegal_onus($includeLoginTime = true, &$errors = null) {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT OLT.ID, INET_NTOA(IP_ADDRESS) as IP_ADDRESS, MODEL, RO, OLT_MODEL.TYPE as TYPE, OLT_STATUS_CACHE.STATUS AS CACHED_STATUS from OLT LEFT JOIN OLT_MODEL on OLT.MODEL=OLT_MODEL.ID LEFT JOIN OLT_STATUS_CACHE ON OLT.ID=OLT_STATUS_CACHE.OLT_ID");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		$all_olt_illegal = array();
		$errors = array();
		foreach ($rows as $row) {
			if (isset($row['CACHED_STATUS']) && strtolower((string) $row['CACHED_STATUS']) === 'offline') {
				continue;
			}
			$snmp_obj = new snmp_oid();
			$types = $row['TYPE'] === 'XPON' ? array('EPON', 'GPON') : array($row['TYPE']);
			$session = null;
			try {
				$session = new SNMP(SNMP::VERSION_2C, $row["IP_ADDRESS"], $row["RO"], 2000000, 1);
				$session->valueretrieval = SNMP_VALUE_LIBRARY;
				$session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
				$session->quick_print = false;
				$status = @$session->get($snmp_obj->get_pon_oid("olt_status_oid", "OLT"));
				if ($status === false || $session->getErrno() !== 0) {
					throw new RuntimeException('OLT status request failed: ' . $session->getError());
				}
				foreach ($types as $type) {
					if (!in_array($type, array('EPON', 'GPON', 'XGSPON'), true)) {
						$errors[] = 'OLT ' . $row['ID'] . ': unsupported OLT type.';
						continue;
					}
					$serialOid = $snmp_obj->get_pon_oid($type === 'EPON' ? 'illegal_onu_mac_address_oid' : 'illegal_onu_sn_oid', $type);
					$timeOid = $snmp_obj->get_pon_oid('illegal_onu_login_time_oid', $type);
					$output = @$session->walk($serialOid);
					$emptyColumnError = "/^Error in packet at '\\.?" . preg_quote(ltrim($serialOid, '.'), '/') . "': No Such Instance currently exists at this OID$/";
					if ($output === false || $session->getErrno() !== 0) {
						$walkError = $session->getError();
						if (preg_match($emptyColumnError, $walkError)) {
							// Empty table: PHP's walk falls back to GET on an empty subtree.
							// GPON/EPON are treated as confirmed empty; XGSPON needs GETNEXT to confirm.
							if ($type === 'XGSPON') {
								$next = @$session->getnext(array($serialOid));
								if (is_array($next) && count($next) === 1 && $session->getErrno() === 0) {
									$nextOid = ltrim((string) key($next), '.');
									if ($this->oid_is_after($nextOid, ltrim($serialOid, '.'))) {
										if (strpos($nextOid, ltrim($serialOid, '.') . '.') !== 0) {
											$output = array();
											$walkError = null;
										} else {
											$output = @$session->walk($serialOid);
											if ($output !== false && $session->getErrno() === 0) {
												$walkError = null;
											} else {
												$walkError = 'retry failed: ' . ($session->getError() ?: 'No successful response.');
											}
										}
									}
								} else {
									$walkError .= '; GETNEXT verification failed: ' . ($session->getError() ?: 'Invalid response.');
								}
							} else {
								$output = array();
								$walkError = null;
							}
						}
						if ($walkError !== null) {
							$errors[] = 'OLT ' . $row['ID'] . ': ' . $type . ' illegal ONU walk failed: ' . $walkError;
							continue;
						}
					}
					$times = array();
					$timeWalkSucceeded = false;
					if ($includeLoginTime && $output) {
						$timeWalk = @$session->walk($timeOid);
						if ($timeWalk === false || $session->getErrno() !== 0) {
							$errors[] = 'OLT ' . $row['ID'] . ': ' . $type . ' login-time walk failed: ' . $session->getError();
						} else {
							$timeWalkSucceeded = true;
							foreach ($timeWalk as $key => $value) {
								$prefix = ltrim($timeOid, '.') . '.';
								$key = ltrim($key, '.');
								if (strpos($key, $prefix) === 0) {
									$times[substr($key, strlen($prefix))] = $value;
								}
							}
						}
					}
					$missingTime = false;
					foreach ($output as $key => $value) {
						$prefix = ltrim($serialOid, '.') . '.';
						$key = ltrim($key, '.');
						if (strpos($key, $prefix) !== 0) {
							$errors[] = 'OLT ' . $row['ID'] . ': unexpected illegal ONU OID.';
							continue;
						}
						$suffix = substr($key, strlen($prefix));
						if (!preg_match('/^([0-9]+)(?:\\.[0-9]+)+$/', $suffix, $match) || (float) $match[1] > 4294967295) {
							$errors[] = 'OLT ' . $row['ID'] . ': invalid illegal ONU index.';
							continue;
						}
						$interface = (int) $match[1];
						if ($type === 'XGSPON') {
							$slot = ($interface >> 21) & 31;
							$port = ($interface >> 15) & 63;
							$valid = $port > 0 && $this->type3ponid($slot, $port) == $interface;
						} else {
							$slot = $interface >> 6;
							$port = $interface & 63;
							$valid = $slot <= 31 && $port > 0;
						}
						try {
							if (!$valid) {
								throw new RuntimeException('invalid PON interface index');
							}
							$serial = inventory_snmp_identity($value, $type);
						} catch (RuntimeException $e) {
							$errors[] = 'OLT ' . $row['ID'] . ': ' . $e->getMessage();
							continue;
						}
						if ($timeWalkSucceeded && !isset($times[$suffix])) {
							$missingTime = true;
						}
						$time = isset($times[$suffix]) ? $this->illegal_onu_time($times[$suffix]) : 'N/A';
						$all_olt_illegal[$row['ID']][] = array($serial, $slot, $port, $time, $type);
					}
					if ($missingTime) {
						$errors[] = 'OLT ' . $row['ID'] . ': some ' . $type . ' illegal ONU login-time rows are unavailable.';
					}
				}
			} catch (RuntimeException $e) {
				$errors[] = 'OLT ' . $row['ID'] . ': ' . $e->getMessage();
			} catch (SNMPException $e) {
				$errors[] = 'OLT ' . $row['ID'] . ': SNMP scan failed: ' . $e->getMessage();
			} finally {
				if ($session !== null) {
					$session->close();
				}
			}
		}
		foreach ($errors as $error) {
			error_log('Illegal ONU scan: ' . $error);
		}
		return $all_olt_illegal;
	}
	private function oid_is_after($candidate, $root) {
		if (!preg_match('/^[0-9]+(?:\\.[0-9]+)+$/D', $candidate)) {
			return false;
		}
		$left = explode('.', $candidate);
		$right = explode('.', $root);
		foreach ($left as $arc) {
			$arc = ltrim($arc, '0');
			if (strlen($arc) > 10 || (strlen($arc) === 10 && strcmp($arc, '4294967295') > 0)) {
				return false;
			}
		}
		for ($i = 0; $i < count($left) && $i < count($right); $i++) {
			$a = ltrim($left[$i], '0');
			$b = ltrim($right[$i], '0');
			if (strlen($a) !== strlen($b)) {
				return strlen($a) > strlen($b);
			}
			$comparison = strcmp($a, $b);
			if ($comparison !== 0) {
				return $comparison > 0;
			}
		}
		return count($left) > count($right);
	}
	private function illegal_onu_time($value) {
		if (!is_string($value) || !preg_match('/^Hex-STRING:\\s*([0-9a-f\\s]+)$/i', trim($value), $match)) {
			return 'N/A';
		}
		$hex = preg_replace('/\\s+/', '', $match[1]);
		if (strlen($hex) < 14) {
			return 'N/A';
		}
		$year = hexdec(substr($hex, 0, 4));
		$month = hexdec(substr($hex, 4, 2));
		$day = hexdec(substr($hex, 6, 2));
		$hour = hexdec(substr($hex, 8, 2));
		$minute = hexdec(substr($hex, 10, 2));
		$second = hexdec(substr($hex, 12, 2));
		if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
			return 'N/A';
		}
		return sprintf('%04d-%02d-%02d,%02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
	}
	function get_Service() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT ID, NAME from SERVICES ORDER BY NAME");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;	
	}
	
	 function delete_onu_via_snmp() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT INET_NTOA(IP_ADDRESS) as IP_ADDRESS, RW from OLT where OLT.ID='$this->old_olt'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
					$this->old_olt_ip_address = $row["IP_ADDRESS"];
					$olt_rw = $row["RW"];
		}
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT PORT_ID, SLOT_ID, CARDS_MODEL.PON_TYPE from PON LEFT JOIN CARDS_MODEL on PON.CARDS_MODEL_ID=CARDS_MODEL.ID where PON.ID='$this->old_pon_port'");
		} catch (PDOException $e) {
			return "Connection Failed:" . $e->getMessage() . "\n";
		}
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$pon_interface = $row["PORT_ID"];
			$slot_id = $row["SLOT_ID"];
			$pon_type = $row["PON_TYPE"];
		}
		if (isset($pon_interface, $slot_id, $pon_type, $olt_rw, $this->old_olt_ip_address, $this->old_pon_onu_id)
			&& in_array($pon_type, array('GPON', 'EPON', 'XGSPON'), true)) {
			$this->old_big_onu_id = $this->type2id($slot_id, $pon_interface, $this->old_pon_onu_id);
			$snmp_obj = new snmp_oid();
			$destroy_oid = $snmp_obj->get_pon_oid("row_status_oid", $pon_type) . "." . $this->old_big_onu_id;
			$session = new SNMP(SNMP::VERSION_2C, $this->old_olt_ip_address, $olt_rw);
			try {
				$success = $session->set($destroy_oid,'i', '6');
				if (!$success || $session->getError()) {
					return 'SNMP ONU removal failed: ' . ($session->getError() ?: 'No successful response.');
				}
			} finally {
				$session->close();
			}
		} else {
			return 'Cannot remove ONU: its OLT or PON location is incomplete.';
		}
	}
	
	function set_ip($id){
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("UPDATE CUSTOMERS SET IP_ADDRESS='$this->onu_ip_address' WHERE ID='$id'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			exit($error);
		}
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT CUSTOMERS.ID as C_ID, CUSTOMERS.NAME, CUSTOMERS.SN, CUSTOMERS.STATE, CUSTOMERS.STATE_RF, CUSTOMERS.AUTO, PON_ONU_ID, CUSTOMERS.PON_PORT, CUSTOMERS.OLT, CUSTOMERS.SERVICE, SERVICES.LINE_PROFILE_ID, SERVICES.SERVICE_PROFILE_ID, OLT.ID, INET_NTOA(OLT.IP_ADDRESS) as IP_ADDRESS, OLT.RW as RW, PON.ID, PON.PORT_ID as PORT_ID, PON.SLOT_ID as SLOT_ID, PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE, LINE_PROFILE.LINE_PROFILE_ID, SERVICE_PROFILE.SERVICE_PROFILE_ID, SERVICE_PROFILE.PORTS as PORTS from CUSTOMERS LEFT JOIN OLT on CUSTOMERS.OLT=OLT.ID LEFT JOIN OLT_MODEL on OLT.MODEL=OLT_MODEL.ID LEFT JOIN PON on CUSTOMERS.PON_PORT=PON.ID LEFT JOIN SERVICES on CUSTOMERS.SERVICE=SERVICES.ID LEFT JOIN LINE_PROFILE on SERVICES.LINE_PROFILE_ID=LINE_PROFILE.ID LEFT JOIN SERVICE_PROFILE on SERVICES.SERVICE_PROFILE_ID=SERVICE_PROFILE.ID LEFT JOIN CARDS_MODEL on PON.CARDS_MODEL_ID=CARDS_MODEL.ID where CUSTOMERS.ID = $id");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$this->olt_ip_address = $row["IP_ADDRESS"];
			$olt_rw = $row["RW"];
			$port_id = $row["PORT_ID"];
			$this->pon_onu_id = $row["PON_ONU_ID"];
			$this->sn = $row["SN"];
			$slot_id = $row["SLOT_ID"];
			$this->ports = $row["PORTS"];
			$line_profile_id = $row["LINE_PROFILE_ID"];
			$service_profile_id = $row["SERVICE_PROFILE_ID"];
			$this->name = $row["NAME"];
			$this->customers_id = $row["C_ID"];
			$this->pon_type = $row["PON_TYPE"];
		}

		$snmp_obj = new snmp_oid();
		$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $olt_rw);
		$index = $slot_id * 10000000 + $port_id * 100000 + $this->pon_onu_id;
		$rcGponOnuNetIpAddr_oid = $snmp_obj->get_pon_oid("rcGponOnuNetIpAddr", "GPON") . "." . $index . ".1";
		$onu_ip_address = long2ip($this->onu_ip_address);
		$session->set($rcGponOnuNetIpAddr_oid, 'a', $onu_ip_address);
		$rcGponOnuNetIpMask_oid = $snmp_obj->get_pon_oid("rcGponOnuNetIpMask", "GPON") . "." . $index . ".1";
		$session->set($rcGponOnuNetIpMask_oid, 'a', $this->netmask);
		$rcGponOnuNetDefaultGateway_oid = $snmp_obj->get_pon_oid("rcGponOnuNetDefaultGateway", "GPON") . "." . $index . ".1";
		$session->set($rcGponOnuNetDefaultGateway_oid, 'a', $this->gateway);
		$rcGponOnuNetVlan_oid = $snmp_obj->get_pon_oid("rcGponOnuNetVlan", "GPON") . "." . $index . ".1";
		$session->set($rcGponOnuNetVlan_oid, 'i', $this->vlan);
	}
	
	function add_onu_via_snmp($sn) {
		// PREPARE SNMPSET TO ADD ONU
        try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT CUSTOMERS.ID as C_ID, CUSTOMERS.NAME, CUSTOMERS.SN, CUSTOMERS.STATE, CUSTOMERS.STATE_RF, CUSTOMERS.AUTO, PON_ONU_ID, CUSTOMERS.PON_PORT, CUSTOMERS.OLT, CUSTOMERS.SERVICE, SERVICES.LINE_PROFILE_ID, SERVICES.SERVICE_PROFILE_ID, OLT.ID, INET_NTOA(OLT.IP_ADDRESS) as IP_ADDRESS, OLT.RW as RW, PON.ID, PON.PORT_ID as PORT_ID, PON.SLOT_ID as SLOT_ID, PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE, LINE_PROFILE.LINE_PROFILE_ID, SERVICE_PROFILE.SERVICE_PROFILE_ID, SERVICE_PROFILE.PORTS as PORTS from CUSTOMERS LEFT JOIN OLT on CUSTOMERS.OLT=OLT.ID LEFT JOIN OLT_MODEL on OLT.MODEL=OLT_MODEL.ID LEFT JOIN PON on CUSTOMERS.PON_PORT=PON.ID LEFT JOIN SERVICES on CUSTOMERS.SERVICE=SERVICES.ID LEFT JOIN LINE_PROFILE on SERVICES.LINE_PROFILE_ID=LINE_PROFILE.ID LEFT JOIN SERVICE_PROFILE on SERVICES.SERVICE_PROFILE_ID=SERVICE_PROFILE.ID LEFT JOIN CARDS_MODEL on PON.CARDS_MODEL_ID=CARDS_MODEL.ID where CUSTOMERS.SN = '$sn'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$this->olt_ip_address = $row["IP_ADDRESS"];
			$olt_rw = $row["RW"];
			$port_id = $row["PORT_ID"];
			$this->pon_onu_id = $row["PON_ONU_ID"];
			$this->sn = $row["SN"];
			$slot_id = $row["SLOT_ID"];
			$this->ports = $row["PORTS"];
			$line_profile_id = $row["LINE_PROFILE_ID"];
			$service_profile_id = $row["SERVICE_PROFILE_ID"];
			$this->name = $row["NAME"];
			$this->customers_id = $row["C_ID"];
			$this->pon_type = $row["PON_TYPE"];
			$this->state = $row["STATE"];
			$this->auto = $row["AUTO"];
			$this->state_rf = $row["STATE_RF"];
		}
		$snmp_obj = new snmp_oid();
		$index = $slot_id * 10000000 + $port_id * 100000 + $this->pon_onu_id;
		$this->big_onu_id = $this->type2id($slot_id, $port_id, $this->pon_onu_id);
		$sn_oid = $snmp_obj->get_pon_oid("onu_sn_oid", $this->pon_type) . "." . $this->big_onu_id;
		$line_profile_oid = $snmp_obj->get_pon_oid("line_profile_oid", $this->pon_type) . "." . $this->big_onu_id;
		$service_profile_oid = $snmp_obj->get_pon_oid("service_profile_oid", $this->pon_type) . "." . $this->big_onu_id;
		$row_status_oid = $snmp_obj->get_pon_oid("row_status_oid", $this->pon_type) . "." . $this->big_onu_id;
		$dtype_oid = $snmp_obj->get_pon_oid("dtype_oid", $this->pon_type) . "." . $this->big_onu_id;
		$state_oid = $snmp_obj->get_pon_oid("onu_active_state_oid", $this->pon_type) . "." . $this->big_onu_id;
		//EXECUTE SNMPSET TO ADD ONU
		$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $olt_rw, 5000000);
		if ($this->pon_type == "GPON") {
			if ($service_profile_id !== null && $service_profile_id !== '') {
				$provisioned = $session->set(array($sn_oid, $line_profile_oid, $service_profile_oid, $row_status_oid), array('s', 'i', 'i', 'i'), array($this->sn, $line_profile_id, $service_profile_id, '4'));
			} else {
				$provisioned = $session->set(array($sn_oid, $row_status_oid), array('s', 'i'), array($this->sn, '4'));
			}
			if (!$provisioned || $session->getError()) {
				$error = 'SNMP ONU provisioning failed: ' . ($session->getError() ?: 'No successful response.');
				$session->close();
				return $error;
			}
		/*	if ($this->state == "NO") {
				$session->set($state_oid, 'i', '2');
			}else{
				$session->set($state_oid, 'i', '1');
			} */
			//SET IP_ADDRESS if configured.
			if ($this->onu_ip_address != "NULL") {
				$rcGponOnuNetIpAddr_oid = $snmp_obj->get_pon_oid("rcGponOnuNetIpAddr", $this->pon_type) . "." . $index . ".1";
				$onu_ip_address = long2ip($this->onu_ip_address);
				$ipUpdated = $session->set($rcGponOnuNetIpAddr_oid, 'a', $onu_ip_address);
				if (!$ipUpdated || $session->getError()) {
					$error = 'SNMP ONU IP configuration failed: ' . ($session->getError() ?: 'No successful response.');
					$session->close();
					return $error;
				}
				$rcGponOnuNetIpMask_oid = $snmp_obj->get_pon_oid("rcGponOnuNetIpMask", $this->pon_type) . "." . $index . ".1";
				$ipUpdated = $session->set($rcGponOnuNetIpMask_oid, 'a', $this->netmask);
				if (!$ipUpdated || $session->getError()) {
					$error = 'SNMP ONU netmask configuration failed: ' . ($session->getError() ?: 'No successful response.');
					$session->close();
					return $error;
				}
				$rcGponOnuNetDefaultGateway_oid = $snmp_obj->get_pon_oid("rcGponOnuNetDefaultGateway", $this->pon_type) . "." . $index . ".1";
				$ipUpdated = $session->set($rcGponOnuNetDefaultGateway_oid, 'a', $this->gateway);
				if (!$ipUpdated || $session->getError()) {
					$error = 'SNMP ONU gateway configuration failed: ' . ($session->getError() ?: 'No successful response.');
					$session->close();
					return $error;
				}
				$rcGponOnuNetVlan_oid = $snmp_obj->get_pon_oid("rcGponOnuNetVlan", $this->pon_type) . "." . $index . ".1";
				$ipUpdated = $session->set($rcGponOnuNetVlan_oid, 'i', $this->vlan);
				if (!$ipUpdated || $session->getError()) {
					$error = 'SNMP ONU VLAN configuration failed: ' . ($session->getError() ?: 'No successful response.');
					$session->close();
					return $error;
				}
			}
		}
		if ($this->pon_type == "EPON") {
			$sn = "0x" . $this->sn;	
			if ($service_profile_id !== null && $service_profile_id !== '') {
				if ($this->state == "YES")
					$provisioned = $session->set(array($sn_oid, $line_profile_oid, $service_profile_oid, $dtype_oid, $row_status_oid, $state_oid), array('x', 'i', 'i', 'i', 'i', 'i'), array($sn, $line_profile_id, $service_profile_id, '0', '4', '1'));
				if ($this->state == "NO")
					$provisioned = $session->set(array($sn_oid, $line_profile_oid, $service_profile_oid, $dtype_oid, $row_status_oid, $state_oid), array('x', 'i', 'i', 'i', 'i', 'i'), array($sn, $line_profile_id, $service_profile_id, '0', '4', '2'));
			} else {
				if ($this->state == "YES")
					$provisioned = $session->set(array($sn_oid, $dtype_oid, $row_status_oid, $state_oid), array('x', 'i', 'i', 'i'), array($sn, '0', '4', '1'));
				if ($this->state == "NO")
					$provisioned = $session->set(array($sn_oid, $dtype_oid, $row_status_oid, $state_oid), array('x', 'i', 'i', 'i'), array($sn, '0', '4', '2'));
			}

		}
		
		if ($this->pon_type == "XGSPON") {
			$gponONUCreateMode_oid = $snmp_obj->get_pon_oid("gponONUCreateMode", $this->pon_type) . "." . $this->big_onu_id;
			$created = $session->set(array($row_status_oid), array('i'), array('4'));
			if (!$created || $session->getError()) {
				$error = 'SNMP ONU row creation failed: ' . ($session->getError() ?: 'No successful response.');
				$session->close();
				return $error;
			}
			$session->close();
			$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $olt_rw, 5000000);
			if ($service_profile_id !== null && $service_profile_id !== '') {
				$provisioned = $session->set(array($sn_oid, $line_profile_oid, $service_profile_oid, $gponONUCreateMode_oid, $row_status_oid), array('s', 'i', 'i', 'i', 'i'), array($this->sn, $line_profile_id, $service_profile_id,  '1', '1'));
			} else {
				$provisioned = $session->set(array($sn_oid, $gponONUCreateMode_oid, $row_status_oid), array('s', 'i', 'i'), array($this->sn, '1', '1'));
			}
		}
		if (!isset($provisioned) || !$provisioned || $session->getError()) {
			$error = 'SNMP ONU provisioning failed: ' . ($session->getError() ?: 'No successful response.');
			$session->close();
			return $error;
		}
		$session->close();
		//SET RF STATE
		if (!empty($this->state_rf)) {
			if ($this->pon_type == "EPON")
				$index_rf = $slot_id * 10000000 + $port_id * 100000 + $this->pon_onu_id * 1000 + 162;						
			if ($this->pon_type == "GPON") {
				if ($this->pon_onu_id < 100) {
					$index_rf = $slot_id * 10000000 + $port_id * 100000 + $this->pon_onu_id * 1000 + 1;		
				}else{
					$index_rf = (3<<28)+($slot_id * 10000000 + $port_id * 100000 + ($this->pon_onu_id%100) * 1000 + 1);
				}
			}
			if ($this->pon_type == "XGSPON") {
				$index_rf = $snmp_obj->RmtOnuXCatvId($slot_id, $port_id, $this->pon_onu_id);
			}
			$onu_rf_status_oid = $snmp_obj->get_pon_oid("onu_rf_status_oid", $this->pon_type) . "." . $index_rf;
			snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
			$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $olt_rw);
			$rfUpdated = $session->set($onu_rf_status_oid, 'i', $this->state_rf);
			if (!$rfUpdated || $session->getError()) {
				$error = 'SNMP ONU RF configuration failed: ' . ($session->getError() ?: 'No successful response.');
				$session->close();
				return $error;
			}
			$session->close();
		}
		//SET UNI STATE
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT UNI_PORT_ID, STATE FROM UNI where CUSTOMER_ID = '$this->customers_id'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}

        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {	
			if ($this->pon_type == "EPON")
				$index_uni = $slot_id * 10000000 + $port_id * 100000 + $this->pon_onu_id * 1000 + $row['UNI_PORT_ID'];						
			if ($this->pon_type == "GPON") {
				if ($this->pon_onu_id < 100) {
					$index_uni = $slot_id * 10000000 + $port_id * 100000 + $this->pon_onu_id * 1000 + $row['UNI_PORT_ID'];		
				}else{
					$index_uni = (3<<28)+(10000000 * $slot_id + 100000 * $port_id + 1000 * ($this->pon_onu_id%100)) + $row['UNI_PORT_ID'];
				}
			}
			if ($this->pon_type == "XGSPON") {
				$index_uni = $snmp_obj->RmtOnuIntId($slot_id, $port_id, $this->pon_onu_id, $row['UNI_PORT_ID']);
			}
			$uni_port_admin_set = $snmp_obj->get_pon_oid("uni_port_admin_set_oid", $this->pon_type) . "." . $index_uni;
			snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
			$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $olt_rw);
			$portUpdated = $session->set($uni_port_admin_set, 'i', $row['STATE']);
			if (!$portUpdated || $session->getError()) {
				$error = 'SNMP ONU port configuration failed: ' . ($session->getError() ?: 'No successful response.');
				$session->close();
				return $error;
			}
			$session->close();
		}
		
	}
	
	function set_name(){
		  try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT CUSTOMERS.ID as C_ID, CUSTOMERS.NAME, CUSTOMERS.SN, CUSTOMERS.STATE, CUSTOMERS.STATE_RF, CUSTOMERS.AUTO, PON_ONU_ID, CUSTOMERS.PON_PORT, CUSTOMERS.OLT, CUSTOMERS.SERVICE, SERVICES.LINE_PROFILE_ID, SERVICES.SERVICE_PROFILE_ID, OLT.ID, INET_NTOA(OLT.IP_ADDRESS) as IP_ADDRESS, OLT.RW as RW, PON.ID, PON.PORT_ID as PORT_ID, PON.SLOT_ID as SLOT_ID, PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE, LINE_PROFILE.LINE_PROFILE_ID, SERVICE_PROFILE.SERVICE_PROFILE_ID, SERVICE_PROFILE.PORTS as PORTS from CUSTOMERS LEFT JOIN OLT on CUSTOMERS.OLT=OLT.ID LEFT JOIN OLT_MODEL on OLT.MODEL=OLT_MODEL.ID LEFT JOIN PON on CUSTOMERS.PON_PORT=PON.ID LEFT JOIN SERVICES on CUSTOMERS.SERVICE=SERVICES.ID LEFT JOIN LINE_PROFILE on SERVICES.LINE_PROFILE_ID=LINE_PROFILE.ID LEFT JOIN SERVICE_PROFILE on SERVICES.SERVICE_PROFILE_ID=SERVICE_PROFILE.ID LEFT JOIN CARDS_MODEL on PON.CARDS_MODEL_ID=CARDS_MODEL.ID where CUSTOMERS.SN = '$this->sn'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$olt_ip_address = $row["IP_ADDRESS"];
			$olt_rw = $row["RW"];
			$port_id = $row["PORT_ID"];
			$pon_onu_id = $row["PON_ONU_ID"];
			$slot_id = $row["SLOT_ID"];
			$name = $row["NAME"];
			$pon_type = $row["PON_TYPE"];
		}
		$snmp_obj = new snmp_oid();
		$big_onu_id = $this->type2id($slot_id, $port_id, $pon_onu_id);
		$description_oid = $snmp_obj->get_pon_oid("description_oid", $pon_type) . "." . $big_onu_id;
		$session = new SNMP(SNMP::VERSION_2C, $olt_ip_address, $olt_rw);
		//SET THE NAME
		$updated = $session->set($description_oid, 's', $name);
		if (!$updated || $session->getError()) {
			$error = 'SNMP ONU name update failed: ' . ($session->getError() ?: 'No successful response.');
			$session->close();
			return $error;
		}
		$session->close();
	}
	function set_state(){
		  try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT CUSTOMERS.ID as C_ID, CUSTOMERS.NAME, CUSTOMERS.SN, CUSTOMERS.STATE, CUSTOMERS.STATE_RF, CUSTOMERS.AUTO, PON_ONU_ID, CUSTOMERS.PON_PORT, CUSTOMERS.OLT, CUSTOMERS.SERVICE, SERVICES.LINE_PROFILE_ID, SERVICES.SERVICE_PROFILE_ID, OLT.ID, INET_NTOA(OLT.IP_ADDRESS) as IP_ADDRESS, OLT.RW as RW, PON.ID, PON.PORT_ID as PORT_ID, PON.SLOT_ID as SLOT_ID, PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE, LINE_PROFILE.LINE_PROFILE_ID, SERVICE_PROFILE.SERVICE_PROFILE_ID, SERVICE_PROFILE.PORTS as PORTS from CUSTOMERS LEFT JOIN OLT on CUSTOMERS.OLT=OLT.ID LEFT JOIN OLT_MODEL on OLT.MODEL=OLT_MODEL.ID LEFT JOIN PON on CUSTOMERS.PON_PORT=PON.ID LEFT JOIN SERVICES on CUSTOMERS.SERVICE=SERVICES.ID LEFT JOIN LINE_PROFILE on SERVICES.LINE_PROFILE_ID=LINE_PROFILE.ID LEFT JOIN SERVICE_PROFILE on SERVICES.SERVICE_PROFILE_ID=SERVICE_PROFILE.ID LEFT JOIN CARDS_MODEL on PON.CARDS_MODEL_ID=CARDS_MODEL.ID where CUSTOMERS.SN = '$this->sn'");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
        while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$olt_ip_address = $row["IP_ADDRESS"];
			$olt_rw = $row["RW"];
			$port_id = $row["PORT_ID"];
			$pon_onu_id = $row["PON_ONU_ID"];
			$slot_id = $row["SLOT_ID"];
			$state = $row["STATE"];
			$pon_type = $row["PON_TYPE"];
		}
		$snmp_obj = new snmp_oid();
		$big_onu_id = $this->type2id($slot_id, $port_id, $pon_onu_id);
		$state_oid = $snmp_obj->get_pon_oid("onu_active_state_oid", $pon_type) . "." . $big_onu_id;
		$session = new SNMP(SNMP::VERSION_2C, $olt_ip_address, $olt_rw);
		//SET STATE
		try {
			$value = $this->state == "NO" ? '2' : ($this->state == "YES" ? '1' : null);
			if ($value === null) {
				return 'Invalid ONU state.';
			}
			$updated = $session->set($state_oid, 'i', $value);
			if (!$updated || $session->getError()) {
				return 'SNMP ONU state update failed: ' . ($session->getError() ?: 'No successful response.');
			}
		} finally {
			$session->close();
		}
	}
	function onu_traffic_rrd() {
		$traffic = array("traffic", "unicast", "broadcast", "multicast");
		foreach ($traffic as $tr) {
			$rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $this->sn . "_" . $tr . ".rrd";
			$opts = array( "--step", "300", "--start", "0",
			   "DS:input:DERIVE:1800:0:U",
			   "DS:output:DERIVE:1800:0:U",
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

			if( $ret == 0 )
			{
				$err = rrd_error();
				return $err;
			}
		}
	}
	
	function onu_eth_ports_rrd() {
		//ETHERNET PORTS RRD
		for ($i=1; $i <= $this->ports; $i++) {
			$rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $this->sn . "_" . $i . ".rrd";
			$opts = array( "--step", "300", "--start", "0",
			   "DS:input:DERIVE:1800:0:U",
			   "DS:output:DERIVE:1800:0:U",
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

			if( $ret == 0 )
			{
				$err = rrd_error();
				return $err;
			}	
		}
	
	}
	
	function onu_power_rrd() {
		$rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $this->sn . "_power.rrd";
		$opts = array( "--step", "300", "--start", "0",
		   "DS:input:GAUGE:1800:U:U",
		   "DS:rxolt:GAUGE:1800:U:U",
           "DS:rfin:GAUGE:1800:U:U",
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

		if( $ret == 0 )
		{
			$err = rrd_error();
			return $err;
		}
	}
	function test_input($data) {
		// Keep stored values unchanged; escape only when rendering HTML.
		return is_string($data) ? trim($data) : $data;
	}

	function type2id($slot, $pon_port, $onu_id) {
        $vif = "0001";
        $slot = str_pad(decbin($slot),5, "0", STR_PAD_LEFT);
        $pon_port = str_pad(decbin($pon_port), 6, "0", STR_PAD_LEFT);
        $onu_id = str_pad(decbin($onu_id), 16, "0", STR_PAD_LEFT);
        $big_onu_id = bindec($vif . $slot . "0" . $pon_port . $onu_id);
        return $big_onu_id;
	}
	function id2type($id) {
		$bin_id = decbin($id);
		$onu_id = bindec(substr($bin_id, -16));
		$pon_port = bindec(substr($bin_id, -22, 6));
		$slot = bindec(substr($bin_id, -28, 5));
		return array($slot, $pon_port, $onu_id);
	}
	function type2ponid ($slot, $pon_port) {
        $slot = decbin($slot);
        $pon_port = str_pad(decbin($pon_port), 6, "0", STR_PAD_LEFT);
        $pon_id = bindec($slot . $pon_port);
        return $pon_id;
	}
	function type3ponid ($slot, $pon_port) {
		$interface_type_id = "1010";
		$system_id = "00";
        $slot = str_pad(decbin($slot), 5, "0", STR_PAD_LEFT);
        $pon_port = str_pad(decbin($pon_port), 6, "0", STR_PAD_LEFT);
        $tail = "000000000000000";
        $pon_id =bindec($interface_type_id . $system_id . $slot . $pon_port . $tail) + 1;       
        return $pon_id;
	}	
	function update_rf_sql() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("UPDATE CUSTOMERS SET STATE_RF = '$this->rf_state' where CUSTOMERS.ID = '$this->customer_id'");
		} catch (PDOException $e) {
			echo "Connection Failed:" . $e->getMessage() . "\n";
			exit;
		}	
	}
	function update_rf_snmp() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT CUSTOMERS.ID, CUSTOMERS.NAME as NAME, SN, PON_ONU_ID, CUSTOMERS.SERVICE, CUSTOMERS.PON_PORT, CUSTOMERS.OLT, CUSTOMERS.STATE_RF, OLT.ID, INET_NTOA(OLT.IP_ADDRESS)as IP_ADDRESS, OLT.NAME as OLT_NAME, OLT.RO as RO, OLT.RW as RW, OLT_MODEL.TYPE, PON.ID as PON_ID, PON.PORT_ID as PORT_ID, PON.SLOT_ID as SLOT_ID, PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE from CUSTOMERS LEFT JOIN OLT on CUSTOMERS.OLT=OLT.ID LEFT JOIN OLT_MODEL on OLT.MODEL=OLT_MODEL.ID LEFT JOIN PON on CUSTOMERS.PON_PORT=PON.ID LEFT JOIN SERVICES on CUSTOMERS.SERVICE=SERVICES.ID LEFT JOIN CARDS_MODEL on PON.CARDS_MODEL_ID=CARDS_MODEL.ID where CUSTOMERS.ID = '$this->customers_id'");
		} catch (PDOException $e) {
			echo "Connection Failed:" . $e->getMessage() . "\n";
			exit;
		}
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$ip_address = $row['IP_ADDRESS'];
			$port_id = $row['PORT_ID'];
			$slot_id = $row['SLOT_ID'];
			$pon_onu_id = $row['PON_ONU_ID'];
			$olt_name = $row['OLT_NAME'];
			$ro = $row['RO'];
			$rw = $row['RW'];
			$olt_type = $row['TYPE'];
			$name = $row['NAME'];
			$pon_type = $row['PON_TYPE']; 
			$rf_val = $row['STATE_RF'];
		}
		
		if ($pon_type == "EPON")
			$index_rf = $slot_id * 10000000 + $port_id * 100000 + $pon_onu_id * 1000 + 162;						
		if ($pon_type == "GPON") {
			if ($pon_onu_id < 100) {
				$index_rf = $slot_id * 10000000 + $port_id * 100000 + $pon_onu_id * 1000 + 1;		
			}else{
				$index_rf = (3<<28)+($slot_id * 10000000 + $port_id * 100000 + ($pon_onu_id%100) * 1000 + 1);
			}
		}
		
		$snmp_obj = new snmp_oid();
		$onu_rf_status_oid = $snmp_obj->get_pon_oid("onu_rf_status_oid", $pon_type) . "." . $index_rf;
		snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
		$session = new SNMP(SNMP::VERSION_2C, $ip_address, $rw);
		$set_rf = $session->set($onu_rf_status_oid, 'i', $rf_val);
	}
	
	
	function get_changed() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT ID, PON_ONU_ID from CUSTOMERS  where CHANGED='YES'");
		} catch (PDOException $e) {
			echo "Connection Failed:" . $e->getMessage() . "\n";
			exit;
		}
		$rows = $result->fetchAll();
		return $rows;	
	}
	function get_Service_name(){
		if (!empty($this->service)) {
			try {
				$conn = db_connect::getInstance();
				$result = $conn->db->query("SELECT NAME from SERVICES  where ID=$this->service");
			} catch (PDOException $e) {
				echo "Connection Failed:" . $e->getMessage() . "\n";
				exit;
			}
			$rows = $result->fetchAll();
			foreach ($rows as $row) 
			return $row["NAME"];
		}
	}
	function not_paid() {
		try {
			$rows = $this->execute("SELECT ID, SN from NOT_PAID")->fetchAll();
		} catch (PDOException $e) {
			return array('Unable to read NOT_PAID: ' . $e->getMessage());
		}
		$errors = array();
		foreach ($rows as $row) {
			$customer = new customers();
			$matches = $customer->check_Auto($row['SN']);
			if (!is_array($matches) || count($matches) !== 1) {
				$errors[] = 'NOT_PAID entry ' . $row['ID'] . ': expected one customer' . (is_string($matches) ? ': ' . $matches : '.');
				continue;
			}
			$customer->setCustomer_id($matches[0]['ID']);
			$error = $customer->get_data_customer();
			if ($error || strcasecmp((string) $customer->getSn(), (string) $row['SN']) !== 0) {
				$errors[] = 'NOT_PAID entry ' . $row['ID'] . ': ' . ($error ?: 'customer not found.');
				continue;
			}
			$customer->setState('NO');
			try {
				if ($customer->getOld_olt() || $customer->getOld_pon_port()) {
					if (!$customer->getOld_olt() || !$customer->getOld_pon_port() || $customer->getOld_pon_onu_id() === null) {
						$errors[] = 'NOT_PAID entry ' . $row['ID'] . ': ONU location is incomplete.';
						continue;
					}
					$location = $this->execute('SELECT CARDS_MODEL.PON_TYPE FROM PON JOIN CARDS_MODEL ON CARDS_MODEL.ID = PON.CARDS_MODEL_ID WHERE PON.ID = :pon AND PON.OLT = :olt',
						array(':pon' => $customer->getOld_pon_port(), ':olt' => $customer->getOld_olt()))->fetch(PDO::FETCH_ASSOC);
					if (!$location || !in_array($location['PON_TYPE'], array('EPON', 'GPON'), true)) {
						$errors[] = 'NOT_PAID entry ' . $row['ID'] . ': cannot safely disable this PON type.';
						continue;
					}
					$error = $customer->set_state();
					if ($error) {
						$errors[] = 'NOT_PAID entry ' . $row['ID'] . ': ' . $error;
						continue;
					}
				}
				$this->db->beginTransaction();
				$this->execute("UPDATE CUSTOMERS SET STATE = 'NO', AUTO = 'YES' WHERE ID = :id", array(':id' => $customer->getCustomers_id()));
				$this->execute('DELETE FROM NOT_PAID WHERE ID = :id', array(':id' => $row['ID']));
				$this->db->commit();
			} catch (PDOException $e) {
				if ($this->db->inTransaction()) {
					$this->db->rollBack();
				}
				$errors[] = 'NOT_PAID entry ' . $row['ID'] . ': database update failed: ' . $e->getMessage();
			} catch (SNMPException $e) {
				$errors[] = 'NOT_PAID entry ' . $row['ID'] . ': SNMP state update failed: ' . $e->getMessage();
			}
		}
		return $errors;
	}
	function find_next_onu_id($requireOlt = false) {
		// FIND FREE ONU_ID
		if (isset($this->olt) && isset($this->pon_port)) {
			try {
				$conn = db_connect::getInstance();
				$result = $conn->db->query("SELECT CARDS_MODEL.PON_TYPE, PON.OLT, PON.SLOT_ID, PON.PORT_ID, INET_NTOA(OLT.IP_ADDRESS) as IP_ADDRESS, OLT.RW	from CARDS_MODEL LEFT JOIN PON on PON.CARDS_MODEL_ID=CARDS_MODEL.ID LEFT JOIN OLT on OLT.ID=PON.OLT where PON.ID='$this->pon_port'");
			} catch (PDOException $e) {
				$error = "Connection Failed:" . $e->getMessage() . "\n";
				return $error;
			}
			while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
				$this->pon_type = $row["PON_TYPE"];
				$pon_olt = $row["OLT"];
				$this->olt_ip_address = $row["IP_ADDRESS"];
				$olt_rw = $row["RW"];
				$slot_id = $row["SLOT_ID"];
				$port_id = $row["PORT_ID"];
			}
			if ($requireOlt && (!isset($pon_olt, $slot_id, $port_id, $olt_rw, $this->olt_ip_address)
				|| (string) $pon_olt !== (string) $this->olt)) {
				return 'PON or OLT configuration is invalid.';
			}
			
			try {
				$conn = db_connect::getInstance();
				$result = $conn->db->query("SELECT PON_ONU_ID from CUSTOMERS where OLT='$this->olt' and PON_PORT='$this->pon_port'");
			} catch (PDOException $e) {
				$error = "Connection Failed:" . $e->getMessage() . "\n";
				return $error;
			}
			$arr2 = array();
			while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$arr2[] = $row['PON_ONU_ID'];
			}
			
			$pon_index = $this->type2ponid($slot_id, $port_id);
			$snmp_obj = new snmp_oid();
			if ($this->pon_type == "EPON"){
				$arr1 = range(1,64);
				$PONPortMinOnuIndex = $snmp_obj->get_pon_oid("rcEponPONPortMinOnuIndex", $this->pon_type) . "." . $pon_index;
			}
			if ($this->pon_type == "GPON"){
				$arr1 = range(1,128);
				$PONPortMinOnuIndex = $snmp_obj->get_pon_oid("rcGponPONPortMinOnuIndex", $this->pon_type) . "." . $pon_index;
			}
			if ($this->pon_type == "XGSPON"){
				$pon_index = $this->type3ponid($slot_id, $port_id);
				$arr1 = range(1,128);
				$PONPortMinOnuIndex = $snmp_obj->get_pon_oid("gponPortMinOnuIndex", $this->pon_type) . "." . $pon_index;
			}
			if ($requireOlt && (!isset($PONPortMinOnuIndex, $pon_olt) || (string) $pon_olt !== (string) $this->olt)) {
				return 'PON or OLT configuration is invalid.';
			}
			if ($requireOlt) {
				$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $olt_rw, 2000000, 1);
				try {
					$snmp_port_min_onu_index = @$session->get($PONPortMinOnuIndex);
					$snmpError = $session->getError();
				} finally {
					$session->close();
				}
				if ($snmp_port_min_onu_index === false || $snmpError
					|| !preg_match('/^(?:INTEGER:\\s*)?([0-9]+)$/', trim($snmp_port_min_onu_index), $match)
					|| !in_array((int) $match[1], $arr1, true)
					|| in_array((string) (int) $match[1], array_map('strval', $arr2), true)) {
					return 'The OLT did not provide an available ONU ID' . ($snmpError ? ': ' . $snmpError : '.');
				}
				return (int) $match[1];
			}
			$session = new SNMP(SNMP::VERSION_2C, $this->olt_ip_address, $olt_rw);
			$snmp_port_min_onu_index = $session->get($PONPortMinOnuIndex);
			$session->close();
			if(!empty($snmp_port_min_onu_index)){
				$pon_onu_id = str_replace("INTEGER: ", "", $snmp_port_min_onu_index);
			}else{
				$arr3 = array_diff($arr1,$arr2);
				$arr3 = array_filter($arr3);
				if (empty($arr3)) {
					$error = "Not Free ONU IDs";
					return $error;
				}
				$pon_onu_id = array_values($arr3)[0];
			}
		}else {
			$pon_onu_id = "NULL";
		}
		return $pon_onu_id;
	}
	function find_free_ip($ip_pool_id){
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT OLT_ID, SERVICE_ID from OLT_IP_POOLS where IP_POOL_ID='$ip_pool_id'");
		} catch (PDOException $e) {
			$error = "Connection 1 Failed:" . $e->getMessage() . "\n";
			exit($error);
		}
		$ip_address_array = array();
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {		
			if (!empty($row["SERVICE_ID"])) { 
				try {
					$conn = db_connect::getInstance();
					$result2 = $conn->db->query("SELECT IP_ADDRESS from CUSTOMERS where OLT='$row[OLT_ID]' and SERVICE='$row[SERVICE_ID]'");
				} catch (PDOException $e) {
					$error2 = "Connection 1 Failed:" . $e->getMessage() . "\n";
					exit($error2);
				}		
			}else{
				try {
					$conn = db_connect::getInstance();
					$result2 = $conn->db->query("SELECT IP_ADDRESS from CUSTOMERS where OLT='$row[OLT_ID]'");
				} catch (PDOException $e) {
					$error2 = "Connection 1 Failed:" . $e->getMessage() . "\n";
					exit($error2);
				}		
			}
			while ($row2 = $result2->fetch(PDO::FETCH_ASSOC)) {
				$ip_address_array[] = $row2['IP_ADDRESS'];
			}

			try {
				$conn = db_connect::getInstance();
				$result3 = $conn->db->query("SELECT ID, INET_NTOA(SUBNET) as SUBNET, INET_NTOA(NETMASK) as NETMASK, START_IP, END_IP, INET_NTOA(GATEWAY) as GATEWAY, VLAN from IP_POOL where ID='$ip_pool_id'");
			} catch (PDOException $e) {
				$error3 = "Connection 1 Failed:" . $e->getMessage() . "\n";
				exit($error3);
			}		
			while ($row3 = $result3->fetch(PDO::FETCH_ASSOC)) {
				$subnet = $row3["SUBNET"];
				$this->netmask = $row3["NETMASK"];
				$start_ip = $row3["START_IP"];
				$end_ip = $row3["END_IP"];
				$this->gateway = $row3["GATEWAY"];
				$this->vlan = $row3["VLAN"];					
			}
			if (!empty($this->old_onu_ip_address)) {
				$this->onu_ip_address = $this->old_onu_ip_address;
			}else{
				$ip_pool_range = range($start_ip, $end_ip);
				$free_ips = array_diff($ip_pool_range,$ip_address_array);
				$free_ips = array_filter($free_ips);
				if (empty($free_ips)) {
					$error = "No Free IP ADDRESS";
				//	exit($error);
				}else{
					$this->onu_ip_address = array_values($free_ips)[0];
				}
			}
		}
	}
}






?>
