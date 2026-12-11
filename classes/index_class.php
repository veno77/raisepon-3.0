<?php
include_once("db_connect_class.php");

class index {
	private $onu_id;
	public $name;
	private $olt_id;
	private $pon_id;
	public $address;
	public $pon_port;
	public $phone_number;
	public $sn;
	public $rf_state;
	private $submit;
	public $online;
	public $offline;
	public $pending;
	private $device_type;
	private $orderby;
	public $initial;
	function __construct() {
		if ($_SERVER["REQUEST_METHOD"] == "POST") {
			$this->onu_id = isset($_POST['onu_id'])	? $this->test_input($_POST['onu_id']) : null;
			$this->name = isset($_POST['name'])	? $this->test_input($_POST['name']) : null;
			$this->address = isset($_POST['address'])	? $this->test_input($_POST['address']) : null;
			$this->olt_id = isset($_POST['olt_id'])	? $this->test_input($_POST['olt_id']) : null;
			$this->pon_id = isset($_POST['pon_id'])	? $this->test_input($_POST['pon_id']) : null;
			$this->pon_port = isset($_POST['pon_port'])	? $this->test_input($_POST['pon_port']) : null;
			$this->phone_number = isset($_POST['phone_number'])	? $this->test_input($_POST['phone_number']) : null;
			$this->sn = isset($_POST['sn']) ? $this->test_input($_POST['sn']) : null;
			$this->online = isset($_POST['online']) ? $this->test_input($_POST['online']) : null;
			$this->offline = isset($_POST['offline']) ? $this->test_input($_POST['offline']) : null;
			$this->pending = isset($_POST['pending']) ? $this->test_input($_POST['pending']) : null;
			$this->device_type = isset($_POST['device_type']) ? $this->test_input($_POST['device_type']) : null;
			$this->orderby = isset($_POST['orderby']) ? $this->test_input($_POST['orderby']) : null;
			$this->submit = isset($_POST['SUBMIT'])	? $this->test_input($_POST['SUBMIT']) : null;
			$this->initial = isset($_POST['initial'])	? $this->test_input($_POST['initial']) : null;
		
		}
		if ($_SERVER["REQUEST_METHOD"] == "GET") {
			$this->onu_id = isset($_GET['id'])	? $this->test_input($_GET['id']) : null;
		}
	}	
	function getInitial(){
		return $this->initial;
	}

	private function db() {
		return db_connect::getInstance()->db;
	}

	private function execute($sql, array $params = array()) {
		$stmt = $this->db()->prepare($sql);
		$stmt->execute($params);
		return $stmt;
	}
	function getSubmit() {
		return $this->submit;
	}
	function setSubmit($submit) {
		$this->submit = $submit;
	}
	function getName() {
		return $this->name;
	}
	function getAddress() {
		return $this->address;
	}
	function getPhoneNumber() {
		return $this->phone_number;
	}
	function getSn() {
		return $this->sn;
	}
	function getOnu_id() {
		return $this->onu_id;
	}
		
	function getOlt_id() {
		return $this->olt_id;
	}
	function setOlt_id($olt_id) {
		$this->olt_id = $olt_id;
	}
	function getPon_id() {
		return $this->pon_id;
	}
	function setPon_id($pon_id) {
		$this->pon_id = $pon_id;
	}
	function getOnline() {
		return $this->online;
	}
	function setOnline($online) {
		$this->online = $online;
	}
	function getOffline() {
		return $this->offline;
	}
	function setOffline($offline) {
		$this->offline = $offline;
	}
	function getPending() {
		return $this->pending;
	}
	function setPending($pending) {
		$this->pending = $pending;
	}
	function getDeviceType() {
		return $this->device_type;
	}
	function setDeviceType($device_type) {
		$this->device_type = $device_type;
	}
	function getOlt_name() {
		try {
			$result = $this->execute(
				'SELECT NAME FROM OLT WHERE ID = :id',
				array(':id' => (int) $this->olt_id)
			);
		} catch (PDOException $e) {
			return null;
		}

		return $result->fetchColumn() ?: null;
	}
	
	function getPon_data() {
		try {
			$result = $this->execute(
				'SELECT PON.ID, PON.NAME, PON.OLT, PON.SLOT_ID, PON.PORT_ID,
						PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE,
						INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO AS RO
				 FROM PON
				 LEFT JOIN CARDS_MODEL ON PON.CARDS_MODEL_ID = CARDS_MODEL.ID
				 LEFT JOIN OLT ON PON.OLT = OLT.ID
				 WHERE PON.ID = :id',
				array(':id' => (int) $this->pon_id)
			);
		} catch (PDOException $e) {
			return null;
		}	
		return $result->fetch(PDO::FETCH_ASSOC) ?: null;
	}
	
	
	
	function get_from_olt() {
		try {
			$result = $this->execute('SELECT ID, NAME FROM OLT ORDER BY NAME');
		} catch (PDOException $e) {
			return array();
		}

		$rows = $result->fetchAll();
		return $rows;		
	}

	function get_device_types($oltId, $ponId) {
		try {
			return $this->execute(
				'SELECT DISTINCT CUSTOMERS.DEVICE_TYPE
				 FROM CUSTOMERS
				 WHERE CUSTOMERS.OLT = :olt_id
				   AND CUSTOMERS.PON_PORT = :pon_id
				   AND CUSTOMERS.DEVICE_TYPE IS NOT NULL
				   AND CUSTOMERS.DEVICE_TYPE <> \'\'
				 ORDER BY CUSTOMERS.DEVICE_TYPE',
				array(':olt_id' => (int) $oltId, ':pon_id' => (int) $ponId)
			)->fetchAll(PDO::FETCH_COLUMN);
		} catch (PDOException $e) {
			error_log('Unable to load ONU device types: ' . $e->getMessage());
			return array();
		}
	}

	function getInventorySnapshots(array $oltIds) {
		if (!$oltIds) {
			return array();
		}
		$placeholders = implode(',', array_fill(0, count($oltIds), '?'));
		try {
			$stmt = $this->execute(
				'SELECT OLT_ID, SNAPSHOT, SCANNED_AT, LAST_ERROR FROM OLT_ONU_INVENTORY WHERE OLT_ID IN (' . $placeholders . ')',
				array_values($oltIds)
			);
			$snapshots = array();
			foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
				try {
					$row['snapshot'] = inventory_decode_snapshot($row['SNAPSHOT']);
					$snapshots[$row['OLT_ID']] = $row;
				} catch (RuntimeException $e) {
					error_log('Invalid ONU inventory for OLT ' . $row['OLT_ID'] . ': ' . $e->getMessage());
					$row['snapshot'] = array();
					$row['LAST_ERROR'] = $row['LAST_ERROR'] ?: $e->getMessage();
					$snapshots[$row['OLT_ID']] = $row;
				}
			}
			return $snapshots;
		} catch (PDOException $e) {
			error_log('Unable to load ONU inventory: ' . $e->getMessage());
			return null;
		} catch (RuntimeException $e) {
			error_log('Unable to load ONU inventory: ' . $e->getMessage());
			return null;
		}
	}
	
	function update_dist($id, $distance){
		try {
			$this->execute(
				'INSERT INTO ONU_DIST (CUSTOMERS_ID, DIST)
				 VALUES (:id, :distance)
				 ON DUPLICATE KEY UPDATE DIST = VALUES(DIST)',
				array(':id' => (int) $id, ':distance' => $distance)
			);
		} catch (PDOException $e) {
			return 'Unable to update distance';
		}
	}	
	function build_table() {
		$where = array();
		$params = array();

		if ($this->submit === 'LOAD') {
			if (!ctype_digit((string) $this->pon_id) || !ctype_digit((string) $this->olt_id)) {
				return array();
			}
			$where[] = 'PON.ID = :pon_id';
			$where[] = 'OLT.ID = :olt_id';
			$params[':pon_id'] = (int) $this->pon_id;
			$params[':olt_id'] = (int) $this->olt_id;
			if ($this->device_type !== null && $this->device_type !== '') {
				$where[] = 'CUSTOMERS.DEVICE_TYPE = :device_type';
				$params[':device_type'] = $this->device_type;
			}
		} elseif ($this->submit === 'SEARCH') {
			if ($this->name !== null && $this->name !== '') {
				$where[] = 'CUSTOMERS.NAME LIKE :name';
				$params[':name'] = '%' . $this->name . '%';
			}
			if ($this->phone_number !== null && $this->phone_number !== '') {
				$where[] = 'CUSTOMERS.PHONE_NUMBER LIKE :phone_number';
				$params[':phone_number'] = '%' . $this->phone_number . '%';
			}
			if ($this->sn !== null && $this->sn !== '') {
				$where[] = 'CUSTOMERS.SN LIKE :sn';
				$params[':sn'] = '%' . $this->sn . '%';
			}
			if ($this->address !== null && $this->address !== '') {
				$where[] = 'CUSTOMERS.ADDRESS LIKE :address';
				$params[':address'] = '%' . $this->address . '%';
			}
		} elseif ($this->submit === 'UNASSIGNED') {
			$where[] = '(CUSTOMERS.OLT IS NULL OR CUSTOMERS.PON_PORT IS NULL)';
		} else {
			return array();
		}
		if (empty($where)) {
			return array();
		}

		$allowedOrderBy = array(
			'NAME' => 'CUSTOMERS.NAME',
			'ADDRESS' => 'CUSTOMERS.ADDRESS',
			'SN' => 'CUSTOMERS.SN',
			'DIST' => 'DIST',
		);
		$orderBy = isset($allowedOrderBy[$this->orderby])
			? $allowedOrderBy[$this->orderby]
			: 'PON_ONU_ID';

		try {
			$result = $this->execute(
				' SELECT CUSTOMERS.ID, CUSTOMERS.NAME, CUSTOMERS.ADDRESS, CUSTOMERS.PHONE_NUMBER,
						SN, SERVICES.NAME AS SERVICE_NAME, OLT.ID AS OLT_ID,
						OLT.NAME AS OLT_NAME, INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS,
						OLT.RO AS RO, OLT_MODEL.TYPE AS TYPE, PON.ID AS PON_ID, PON.OLT AS PON_OLT_ID,
						PON.NAME AS PON_NAME, PON.PORT_ID, PON.SLOT_ID,
						PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE, PON_ONU_ID, DIST,
						ONU_STATUS_CACHE.STATUS AS CACHED_STATUS,
						ONU_STATUS_CACHE.OFFLINE_REASON AS CACHED_OFFLINE_REASON,
						ONU_STATUS_CACHE.POLLED_AT AS STATUS_POLLED_AT,
						ONU_RX_POWER.RX_POWER AS CACHED_RX_POWER
				 FROM CUSTOMERS
				 LEFT JOIN SERVICES ON CUSTOMERS.SERVICE = SERVICES.ID
				 LEFT JOIN OLT ON CUSTOMERS.OLT = OLT.ID
				 LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID
				 LEFT JOIN PON ON CUSTOMERS.PON_PORT = PON.ID
				 LEFT JOIN CARDS_MODEL ON PON.CARDS_MODEL_ID = CARDS_MODEL.ID
				 LEFT JOIN (
					 SELECT d.CUSTOMERS_ID, d.DIST
					 FROM ONU_DIST AS d
					 INNER JOIN (
						 SELECT CUSTOMERS_ID, MAX(ID) AS ID
						 FROM ONU_DIST
						 GROUP BY CUSTOMERS_ID
					 ) AS latest ON latest.ID = d.ID
				 ) AS ONU_DIST ON CUSTOMERS.ID = ONU_DIST.CUSTOMERS_ID
				 LEFT JOIN ONU_STATUS_CACHE ON CUSTOMERS.ID = ONU_STATUS_CACHE.CUSTOMERS_ID
				 LEFT JOIN (
					 SELECT p.CUSTOMERS_ID, p.RX_POWER
					 FROM ONU_RX_POWER AS p
					 INNER JOIN (
						 SELECT CUSTOMERS_ID, MAX(ID) AS ID
						 FROM ONU_RX_POWER
						 GROUP BY CUSTOMERS_ID
					 ) AS latest_power ON latest_power.ID = p.ID
				 ) AS ONU_RX_POWER ON CUSTOMERS.ID = ONU_RX_POWER.CUSTOMERS_ID
				 WHERE ' . implode(' AND ', $where) .
				 ' ORDER BY ' . $orderBy,
				$params
			);
		} catch (PDOException $e) {
			return array();
		}
		$rows = $result->fetchAll();
		return $rows;			
	} 
	
	function calc_last_online($last_online){
		$last_online = str_replace('Hex-STRING: ', '', (string) $last_online);
		$loa = preg_split('/\s+/', trim($last_online));
		if (count($loa) < 6) {
			return null;
		}
		$year = $loa[0] . $loa[1];
		$year = hexdec($year);
		$month = hexdec($loa[2]);
		$day = hexdec($loa[3]);
		$hour = hexdec($loa[4]);
		$hour = str_pad($hour, 2, '0', STR_PAD_LEFT);
		$minute = hexdec($loa[5]);
		$minute = str_pad($minute, 2, '0', STR_PAD_LEFT);	
		$last_online = $year . "-". $month . "-". $day . "  " . $hour . ":" . $minute ;
		return $last_online;
	}
	
	function get_rx_power($id) {
		try {
			$result = $this->execute(
				'SELECT RX_POWER FROM ONU_RX_POWER WHERE CUSTOMERS_ID = :id',
				array(':id' => (int) $id)
			);
		} catch (PDOException $e) {
			return null;
		}
		return $result->fetchColumn();
	}
	
	function test_input($data) {
			return is_string($data) ? trim($data) : null;
		}	
}




?>
