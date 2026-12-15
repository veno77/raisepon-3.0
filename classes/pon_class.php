<?php
include_once("db_connect_class.php");
class pon {
	private $pon_id;
	private $name;
	public $olt;
	public $slot_id;
	public $port_id;
	public $cards_model_id;
	private $submit;
	private $ip_address;
	
	function __construct() {
		if (!empty($_SERVER["REQUEST_METHOD"])) {
			if ($_SERVER["REQUEST_METHOD"] == "POST") {
				$this->pon_id = isset($_POST['pon_id'])	? $this->test_input($_POST['pon_id']) : null;
				$this->name = isset($_POST['name'])	? $this->test_input($_POST['name']) : null;
				$this->olt = isset($_POST['olt'])	? $this->test_input($_POST['olt']) : null;
				$this->slot_id = isset($_POST['slot_id'])	? $this->test_input($_POST['slot_id']) : null;
				$this->port_id = isset($_POST['port_id'])	? $this->test_input($_POST['port_id']) : null;
				$this->cards_model_id = isset($_POST['cards_model_id'])	? $this->test_input($_POST['cards_model_id']) : null;
				$this->submit = isset($_POST['SUBMIT'])	? $this->test_input($_POST['SUBMIT']) : null;
			}
			
			if ($_SERVER["REQUEST_METHOD"] == "GET") {
				$this->pon_id = isset($_GET['id'])	? $this->test_input($_GET['id']) : null;
				$this->olt = isset($_GET['olt'])	? $this->test_input($_GET['olt']) : null;
			}
		}
	}
	
	function getSubmit() {
		return $this->submit;
	}
	function getPon_id() {
		return $this->pon_id;
	}
	
	function getName() {
		return $this->name;
	}
	
	function getOlt() {
		return $this->olt;
	}

	public static function decode_discovered_port_index($index, $type) {
		$index = filter_var($index, FILTER_VALIDATE_INT, array(
			'options' => array('min_range' => 1, 'max_range' => 4294967295),
		));
		if ($index === false) {
			throw new RuntimeException('The OLT returned an invalid PON index.');
		}
		if ($type === 'XGSPON') {
			$raw = $index - 1;
			$slot = ($raw >> 21) & 31;
			$port = ($raw >> 15) & 63;
		} elseif ($type === 'GPON' || $type === 'EPON') {
			$slot = intdiv($index, 64);
			$port = $index % 64;
		} else {
			throw new RuntimeException('Unsupported PON type: ' . $type);
		}
		if ($slot < 0 || $slot > 31 || $port < 1 || $port > 63) {
			throw new RuntimeException('The OLT returned an invalid PON slot or port.');
		}
		return array('slot' => $slot, 'port' => $port);
	}

	public function discover_pon_ports() {
		$conn = db_connect::getInstance();
		$stmt = $conn->db->prepare(
			'SELECT OLT.ID, INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO, OLT_MODEL.TYPE, OLT_STATUS_CACHE.STATUS
			 FROM OLT
			 LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID
			 LEFT JOIN OLT_STATUS_CACHE ON OLT.ID = OLT_STATUS_CACHE.OLT_ID
			 WHERE OLT.ID = ?'
		);
		$stmt->execute(array((int) $this->olt));
		$olt = $stmt->fetch(PDO::FETCH_ASSOC);
		if (!$olt) {
			throw new RuntimeException('OLT not found.');
		}
		if ($olt['STATUS'] !== null && $olt['STATUS'] !== 'online') {
			throw new RuntimeException('The OLT is cached as offline; refresh its status before discovery.');
		}
		$types = $olt['TYPE'] === 'XPON'
			? array('EPON', 'GPON')
			: array($olt['TYPE']);
		foreach ($types as $type) {
			if (!in_array($type, array('EPON', 'GPON', 'XGSPON'), true)) {
				throw new RuntimeException('The OLT has an unsupported PON model type.');
			}
		}
		$snmp = new snmp_oid();
		$discovered = array();

		foreach ($types as $type) {
			$indexOid = $snmp->get_pon_oid(
				$type === 'EPON' ? 'rcEponPONPortIndex' : 'rcGponPONPortIndex',
				$type
			);
			$session = new SNMP(SNMP::VERSION_2C, $olt['IP_ADDRESS'], $olt['RO'], 3000000, 1);
			try {
				$session->valueretrieval = SNMP_VALUE_PLAIN;
				$session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
				$session->quick_print = false;
				$walk = @$session->walk($indexOid);
				if (!is_array($walk) || $session->getErrno() !== 0) {
					$error = $session->getError();
					if ($olt['TYPE'] === 'XPON' && stripos((string) $error, 'No Such Instance') !== false) {
						continue;
					}
					throw new RuntimeException('Unable to walk ' . $type . ' PON interfaces.');
				}
				foreach ($walk as $oid => $rawIndex) {
					if (preg_match('/(\d+)\s*$/', (string) $rawIndex, $matches)) {
						$index = (int) $matches[1];
					} elseif (preg_match('/\.(\d+)$/', ltrim((string) $oid, '.'))) {
						$index = (int) substr(strrchr((string) $oid, '.'), 1);
					} else {
						throw new RuntimeException('The ' . $type . ' PON index response could not be parsed.');
					}
					$location = self::decode_discovered_port_index($index, $type);
					$key = implode(':', array($type, $location['slot'], $location['port']));
					$name = 'PON ' . $location['slot'] . '/' . $location['port'];
					$descriptionOid = $snmp->get_pon_oid('ifDescr', $type === 'XGSPON' ? 'XGSPON_OLT' : 'OLT');
					$description = @$session->get($descriptionOid . '.' . $index);
					if (is_string($description) && trim($description) !== '') {
						$description = preg_replace('/^(?:STRING|OCTET STRING):\s*/i', '', trim($description));
						$description = trim($description, " \t\n\r\0\x0B\"");
						if ($description !== '') {
							$name = $description;
						}
					}
					$discovered[$key] = array(
						'key' => $key,
						'type' => $type,
						'slot' => $location['slot'],
						'port' => $location['port'],
						'index' => $index,
						'name' => substr($name, 0, 255),
						'exists' => false,
						'card_model_id' => null,
						'candidates' => array(),
						'slot_error' => null,
					);
				}
			} finally {
				$session->close();
			}
		}

		if (!$discovered) {
			throw new RuntimeException('The OLT did not return any PON interfaces.');
		}
		ksort($discovered);
		$existingStmt = $conn->db->prepare(
			'SELECT PON.ID, PON.SLOT_ID, PON.PORT_ID, PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE
			 FROM PON
			 LEFT JOIN CARDS_MODEL ON PON.CARDS_MODEL_ID = CARDS_MODEL.ID
			 WHERE PON.OLT = ?'
		);
		$existingStmt->execute(array((int) $this->olt));
		$existingLocations = array();
		$existingSlots = array();
		foreach ($existingStmt->fetchAll(PDO::FETCH_ASSOC) as $existing) {
			$locationKey = $existing['SLOT_ID'] . ':' . $existing['PORT_ID'];
			$existingLocations[$locationKey] = $existing;
			$slotKey = $existing['PON_TYPE'] . ':' . $existing['SLOT_ID'];
			$modelId = (int) $existing['CARDS_MODEL_ID'];
			if (isset($existingSlots[$slotKey]) && $existingSlots[$slotKey] !== $modelId) {
				$existingSlots[$slotKey] = false;
			} elseif (!isset($existingSlots[$slotKey])) {
				$existingSlots[$slotKey] = $modelId;
			}
		}
		$modelsStmt = $conn->db->query('SELECT ID, NAME, PON_TYPE, PORTS FROM CARDS_MODEL ORDER BY PORTS, NAME');
		$models = $modelsStmt->fetchAll(PDO::FETCH_ASSOC);
		$modelsById = array();
		foreach ($models as $model) {
			$modelsById[(int) $model['ID']] = $model;
		}
		$maxPorts = array();
		foreach ($discovered as $port) {
			$slotKey = $port['type'] . ':' . $port['slot'];
			$maxPorts[$slotKey] = max(
				isset($maxPorts[$slotKey]) ? $maxPorts[$slotKey] : 0,
				(int) $port['port']
			);
		}

		foreach ($discovered as &$port) {
			$locationKey = $port['slot'] . ':' . $port['port'];
			if (isset($existingLocations[$locationKey])) {
				$port['exists'] = true;
				$port['card_model_id'] = (int) $existingLocations[$locationKey]['CARDS_MODEL_ID'];
				$port['existing_type'] = $existingLocations[$locationKey]['PON_TYPE'];
				continue;
			}
			$slotKey = $port['type'] . ':' . $port['slot'];
			if (!empty($existingSlots[$slotKey])) {
				$existingModelId = $existingSlots[$slotKey];
				if (!isset($modelsById[$existingModelId])) {
					$port['slot_error'] = 'The existing card model is missing from CARDS_MODEL.';
				} elseif ((int) $modelsById[$existingModelId]['PORTS'] >= $maxPorts[$slotKey]) {
					$port['card_model_id'] = $existingModelId;
				} else {
					$port['slot_error'] = 'The existing card model cannot support all discovered ports.';
				}
				continue;
			}
			if (array_key_exists($slotKey, $existingSlots) && $existingSlots[$slotKey] === false) {
				$port['slot_error'] = 'The slot already has inconsistent card models configured.';
				continue;
			}
			foreach ($models as $model) {
				if ($model['PON_TYPE'] === $port['type'] && (int) $model['PORTS'] >= $maxPorts[$slotKey]) {
					$port['candidates'][] = $model;
				}
			}
			if (count($port['candidates']) === 1) {
				$port['card_model_id'] = (int) $port['candidates'][0]['ID'];
			}
		}
		unset($port);
		return array_values($discovered);
	}

	public function import_discovered_pons(array $selectedModels) {
		$ports = $this->discover_pon_ports();
		$conn = db_connect::getInstance();
		$insert = $conn->db->prepare(
			'INSERT INTO PON (NAME, OLT, SLOT_ID, PORT_ID, CARDS_MODEL_ID) VALUES (?, ?, ?, ?, ?)'
		);
		$exists = $conn->db->prepare(
			'SELECT COUNT(*) FROM PON WHERE OLT = ? AND SLOT_ID = ? AND PORT_ID = ?'
		);
		$models = $conn->db->prepare(
			'SELECT ID, PON_TYPE, PORTS FROM CARDS_MODEL WHERE ID = ?'
		);
		$selectedBySlot = array();
		$inserted = 0;

		$conn->db->beginTransaction();
		try {
			foreach ($ports as $port) {
				if ($port['exists']) {
					continue;
				}
				$slotKey = $port['type'] . ':' . $port['slot'];
				if ($port['slot_error']) {
					throw new RuntimeException($port['slot_error'] . ' (' . $slotKey . ')');
				}
				$modelId = $port['card_model_id'];
				if (!$modelId && isset($selectedModels[$slotKey])) {
					$modelId = (int) $selectedModels[$slotKey];
				}
				if (!$modelId) {
					throw new RuntimeException('Select a card model for ' . $slotKey . '.');
				}
				$models->execute(array($modelId));
				$model = $models->fetch(PDO::FETCH_ASSOC);
				if (!$model || $model['PON_TYPE'] !== $port['type'] || (int) $model['PORTS'] < (int) $port['port']) {
					throw new RuntimeException('The selected card model does not support ' . $slotKey . '.');
				}
				if (isset($selectedBySlot[$slotKey]) && $selectedBySlot[$slotKey] !== $modelId) {
					throw new RuntimeException('All ports in one slot must use the same card model.');
				}
				$selectedBySlot[$slotKey] = $modelId;
				$exists->execute(array((int) $this->olt, $port['slot'], $port['port']));
				if ((int) $exists->fetchColumn() > 0) {
					continue;
				}
				$insert->execute(array(
					$port['name'],
					(int) $this->olt,
					$port['slot'],
					$port['port'],
					$modelId,
				));
				$inserted++;
			}
			$conn->db->commit();
		} catch (Throwable $e) {
			if ($conn->db->inTransaction()) {
				$conn->db->rollBack();
			}
			throw $e;
		}
		return $inserted;
	}
	
	function getSlot_id() {
		return $this->slot_id;
	}
	function getPort_id() {
		return $this->port_id;
	}
	function getCards_model_id() {
		return $this->cards_model_id;
	}
	
	function create_pon() {
		// CHECK PORT NUMBER with CARD MAXIMUM SUPPORTED
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare('SELECT PORTS FROM CARDS_MODEL WHERE ID = ?');
			$result->execute(array($this->cards_model_id));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$row = $result->fetch(PDO::FETCH_ASSOC);
		if (!$row) {
			return 'ERROR! Unknown card model!';
		}
		if ($this->port_id > $row["PORTS"]) {
			$error = "ERROR!  EXCEEDED CARD SUPPORTED PORTS LIMIT!";
			return $error;
		}
		
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare(
				'INSERT INTO PON (NAME, OLT, SLOT_ID, PORT_ID, CARDS_MODEL_ID) VALUES (?, ?, ?, ?, ?)'
			);
			$result->execute(array(
				$this->name,
				$this->olt,
				$this->slot_id,
				$this->port_id,
				$this->cards_model_id,
			));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		
			
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare(
				'SELECT INET_NTOA(IP_ADDRESS) AS IP_ADDRESS, OLT_MODEL.TYPE
				 FROM OLT LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID
				 WHERE OLT.ID = ?'
			);
			$result->execute(array($this->olt));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$ip_address = $row['IP_ADDRESS'] ;
			$type = $row['TYPE'];
		}
		
		//CREATE RRD
		$traffic = array("traffic", "unicast", "broadcast", "multicast");
		foreach ($traffic as $tr) {
			$rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $ip_address . "_" . $this->type2ponid($this->slot_id,$this->port_id) . "_" . $tr . ".rrd";
			$opts = array("--step", "300", "--start", "0",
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
	}
	 
	
	function edit_pon() {
		
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare('UPDATE PON SET NAME = ? WHERE ID = ?');
			$result->execute(array($this->name, $this->pon_id));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
	}
	
	function delete_pon() {
		
		// CHECK IF PON IS ASSIGNED TO ANY CUSTOMER
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare('SELECT PON_PORT FROM CUSTOMERS WHERE PON_PORT = ? LIMIT 1');
			$result->execute(array($this->pon_id));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		if ($result->fetch(PDO::FETCH_ASSOC)) {
			$error = "PON PORT IS ASSIGNED TO CUSTOMERS, Please remove PON PORT from customers to Delete it!";
			return $error;
		}
		//DELETE PON from Database
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare('DELETE FROM PON WHERE ID = ?');
			$result->execute(array($this->pon_id));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare(
				'SELECT INET_NTOA(IP_ADDRESS) AS IP_ADDRESS, OLT_MODEL.TYPE
				 FROM OLT LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID
				 WHERE OLT.ID = ?'
			);
			$result->execute(array($this->olt));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}

                while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
                        $ip_address = $row['IP_ADDRESS'] ;
                        $type = $row['TYPE'];
                }
	
		//DELETE RRD files
		$traffic = array("traffic", "unicast", "broadcast", "multicast");
		foreach ($traffic as $tr) {
			$rrd_name = dirname(dirname(__FILE__)) . "/rrd/" . $ip_address . "_" . $this->type2ponid($this->slot_id,$this->port_id) . "_" . $tr . ".rrd";
			unlink($rrd_name);
		}
	}
	
	function build_table_pon() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare(
				'SELECT PON.ID, PON.NAME AS NAME, PON.OLT, SLOT_ID, PORT_ID, CARDS_MODEL_ID,
				        CARDS_MODEL.NAME AS CARDS_MODEL_NAME
				 FROM PON
				 LEFT JOIN OLT ON PON.OLT = OLT.ID
				 LEFT JOIN CARDS_MODEL ON PON.CARDS_MODEL_ID = CARDS_MODEL.ID
				 WHERE OLT.ID = ?
				 ORDER BY SLOT_ID, PORT_ID'
			);
			$result->execute(array($this->olt));
		} catch (PDOException $e) {
			$error =  "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
			
	} 
	
	
	function get_data_pon() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare(
				'SELECT ID, NAME, OLT, SLOT_ID, PORT_ID, CARDS_MODEL_ID FROM PON WHERE ID = ?'
			);
			$result->execute(array($this->pon_id));
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			$this->pon_id =  $row["ID"];
			$this->name = $row["NAME"];
			$this->slot_id = $row["SLOT_ID"];
			$this->port_id = $row["PORT_ID"];
			$this->cards_model_id = $row["CARDS_MODEL_ID"];
			$this->olt = $row["OLT"];
		}	
		
		
	}
	
	function get_from_olt() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT * from OLT");
		} catch (PDOException $e) {
			$error =  "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;		
	}
	
	function get_Cards_model() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->query("SELECT * from CARDS_MODEL");
		} catch (PDOException $e) {
			$error = "Connection Failed:" . $e->getMessage() . "\n";
			return $error;
		}
		$rows = $result->fetchAll();
		return $rows;
	}
	
	function getOlt_name() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare('SELECT NAME FROM OLT WHERE ID = ?');
			$result->execute(array($this->olt));
		} catch (PDOException $e) {
			echo "Connection Failed:" . $e->getMessage() . "\n";
			exit;
		}

		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			return $row['NAME'];
		}
	}
	
	function getCards_model_name() {
		try {
			$conn = db_connect::getInstance();
			$result = $conn->db->prepare('SELECT NAME FROM CARDS_MODEL WHERE ID = ?');
			$result->execute(array($this->cards_model_id));
		} catch (PDOException $e) {
			echo "Connection Failed:" . $e->getMessage() . "\n";
			exit;
		}

		while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
			return $row['NAME'];
		}
	}
	function test_input($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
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
	
}




?>
