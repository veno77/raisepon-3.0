<?php
// Run without the SNMP extension: php tests/update_auto_test.php
if (class_exists('SNMP')) {
    echo "Automatic update mock skipped: SNMP extension is loaded.\n";
    exit;
}
define('SNMP_VALUE_LIBRARY', 0);
define('SNMP_OID_OUTPUT_NUMERIC', 0);
if (!class_exists('SNMP')) {
class SNMP {
    const VERSION_2C = 1;
    public $valueretrieval;
    public $oid_output_format;
    public $quick_print;
    public $ip;
    private $error = '';
    public function __construct($version, $ip, $community, $timeout = null, $retries = null) { $this->ip = $ip; }
    public function get($oid) {
        $GLOBALS['gets'][] = $oid;
        if ($this->ip === 'timeout') { $this->error = 'timeout'; return false; }
        if (isset($GLOBALS['free_oid']) && $oid === $GLOBALS['free_oid']) {
            if ($GLOBALS['mode'] === '--no-free-id') { $this->error = 'timeout'; return false; }
            return isset($GLOBALS['free_value']) ? $GLOBALS['free_value'] : 'INTEGER: 7';
        }
        return 'Timeticks: 1';
    }
    public function walk($oid) {
        $GLOBALS['walked'][] = $oid;
        if (!empty($GLOBALS['walk_responses'][$oid])) {
            $response = array_shift($GLOBALS['walk_responses'][$oid]);
            $this->error = $response['error'];
            return $response['result'];
        }
        if (!array_key_exists($oid, $GLOBALS['walks'])) { $this->error = 'walk failed'; return false; }
        $this->error = '';
        return $GLOBALS['walks'][$oid];
    }
    public function getnext($oids) {
        $GLOBALS['next_requests'][] = $oids;
        $this->error = $GLOBALS['next_error'];
        return $GLOBALS['next_response'];
    }
    public function getErrno() { return $this->error === '' ? 0 : 1; }
    public function getError() { return $this->error; }
    public function set($oid, $type, $value) {
        $GLOBALS['sets'][] = array($oid, $value);
        if ($GLOBALS['fail_set']) { $this->error = 'set failed'; return false; }
        return true;
    }
    public function close() { $GLOBALS['closed']++; }
}
}
require_once dirname(__DIR__) . '/common.php';
require_once dirname(__DIR__) . '/classes/customers_class.php';

class AutoResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function fetch($mode = null) { return array_shift($this->rows) ?: false; }
    public function fetchAll() { return $this->rows; }
    public function fetchColumn() { $row = $this->fetch(); return $row ? reset($row) : false; }
    public function rowCount() { return count($this->rows); }
}
class AutoStatement {
    private $db;
    private $sql;
    private $result;
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function execute($params) { $this->result = $this->db->run($this->sql, $params); }
    public function fetch($mode = null) { return $this->result->fetch($mode); }
    public function fetchAll() { return $this->result->fetchAll(); }
    public function fetchColumn() { return $this->result->fetchColumn(); }
}
class AutoDatabase {
    public $olts = array();
    public $queue = array();
    public $customers = array();
    public $writes = array();
    public $transaction = false;
    public $location_type = 'EPON';
    public function query($sql) { return $this->run($sql, array()); }
    public function prepare($sql) { return new AutoStatement($this, $sql); }
    public function beginTransaction() { $this->transaction = true; }
    public function inTransaction() { return $this->transaction; }
    public function commit() { $this->transaction = false; }
    public function rollBack() { $this->transaction = false; }
    public function run($sql, $params) {
        if (strpos($sql, 'SELECT OLT.ID,') === 0) { return new AutoResult($this->olts); }
        if (strpos($sql, 'SELECT ID, SN from NOT_PAID') === 0) { return new AutoResult($this->queue); }
        if (strpos($sql, 'SELECT CUSTOMERS.ID, CUSTOMERS.NAME, ADDRESS') === 0) {
            foreach ($this->customers as $customer) {
                if ($customer['SN'] === $params[':value'] || (string) $customer['ID'] === (string) $params[':value']) {
                    return new AutoResult(array($customer));
                }
            }
            return new AutoResult(array());
        }
        if (strpos($sql, 'SELECT CARDS_MODEL.PON_TYPE FROM PON') === 0) {
            return new AutoResult(array(array('PON_TYPE' => $this->location_type)));
        }
        if (strpos($sql, 'SELECT INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO, CARDS_MODEL.PON_TYPE') === 0) {
            return new AutoResult(array(array('IP_ADDRESS' => 'mock', 'RO' => 'mock', 'PON_TYPE' => 'EPON')));
        }
        if (strpos($sql, 'SELECT 1 FROM NOT_PAID') === 0) { return new AutoResult(array()); }
        if (strpos($sql, 'SELECT ID, AUTO from CUSTOMERS') === 0) {
            if (!$this->customers) { return new AutoResult(array(array('ID' => 10, 'AUTO' => 'YES'))); }
            $matches = array();
            foreach ($this->customers as $customer) {
                if ($customer['SN'] === $params[':sn']) { $matches[] = array('ID' => $customer['ID'], 'AUTO' => $customer['AUTO']); }
            }
            return new AutoResult($matches);
        }
        if (strpos($sql, 'SELECT PON.ID, CARDS_MODEL.PON_TYPE') === 0) {
            return new AutoResult(isset($GLOBALS['mode']) && in_array($GLOBALS['mode'], array('--success', '--no-free-id', '--provision-fail', '--disabled-xgs'), true)
                ? array(array('ID' => 2, 'PON_TYPE' => 'XGSPON')) : array());
        }
        if (strpos($sql, 'SELECT SERVICE, OLT, PON_PORT, PON_ONU_ID, SN FROM CUSTOMERS') === 0) {
            $c = $this->customers[0];
            return new AutoResult(array(array('SERVICE' => $c['SERVICE'], 'OLT' => $c['OLT'], 'PON_PORT' => $c['PON_PORT'], 'PON_ONU_ID' => $c['PON_ONU_ID'], 'SN' => $c['SN'])));
        }
        if (strpos($sql, 'SELECT CARDS_MODEL.PON_TYPE, PON.OLT, PON.SLOT_ID') === 0) {
            return new AutoResult(array(array('PON_TYPE' => 'XGSPON', 'OLT' => 1, 'SLOT_ID' => 1, 'PORT_ID' => 2, 'IP_ADDRESS' => 'mock', 'RW' => 'mock')));
        }
        if (strpos($sql, 'SELECT PON_ONU_ID from CUSTOMERS') === 0 || strpos($sql, 'SELECT 1 FROM CUSTOMERS') === 0
            || strpos($sql, 'SELECT IP_POOL_ID from OLT_IP_POOLS') === 0 || strpos($sql, 'SELECT UNI_PORT_ID') === 0) {
            return new AutoResult(array());
        }
        if (strpos($sql, 'UPDATE CUSTOMERS SET NAME') === 0) {
            $this->writes[] = array($sql, $params);
            return new AutoResult(array());
        }
        if (strpos($sql, 'SELECT CUSTOMERS.ID as C_ID') === 0) {
            return new AutoResult(array(array('C_ID' => 10, 'NAME' => 'Test', 'SN' => 'RCMG12345678', 'AUTO' => 'YES',
                'STATE_RF' => null, 'PORTS' => 1, 'LINE_PROFILE_ID' => 3, 'SERVICE_PROFILE_ID' => 5,
                'IP_ADDRESS' => 'mock', 'RW' => 'mock', 'PORT_ID' => 2, 'PON_ONU_ID' => 7, 'SLOT_ID' => 1,
                'STATE' => 'YES', 'PON_TYPE' => isset($GLOBALS['mode']) && in_array($GLOBALS['mode'], array('--success', '--no-free-id', '--provision-fail'), true) ? 'XGSPON' : 'EPON')));
        }
        if (strpos($sql, 'UPDATE CUSTOMERS SET STATE') === 0 || strpos($sql, 'DELETE FROM NOT_PAID') === 0) {
            $this->writes[] = array($sql, $params);
            return new AutoResult(array());
        }
        throw new RuntimeException('Unexpected query: ' . $sql);
    }
}
function check_auto($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
$db = new AutoDatabase();
$connection = (new ReflectionClass('db_connect'))->newInstanceWithoutConstructor();
$connection->db = $db;
$instance = new ReflectionProperty('db_connect', 'instance');
$instance->setAccessible(true);
$instance->setValue(null, $connection);
$oids = new snmp_oid();
$xsn = $oids->get_pon_oid('illegal_onu_sn_oid', 'XGSPON');
$xtime = $oids->get_pon_oid('illegal_onu_login_time_oid', 'XGSPON');
$esn = $oids->get_pon_oid('illegal_onu_mac_address_oid', 'EPON');
$gsn = $oids->get_pon_oid('illegal_onu_sn_oid', 'GPON');
$suffix = '2686517249.82.67.77.71.49.50.51.52.53.54.55.56';
$walks = array(
    $xsn => array(".$xsn.$suffix" => 'STRING: "RCMG12345678"'),
    $xtime => array(".$xtime.$suffix" => 'Hex-STRING: ' . str_repeat('00 ', 128)),
    $esn => array(".$esn.66.170.187.0.17.34.255" => 'Hex-STRING: AA BB 00 11 22 FF'),
    $gsn => array(".$gsn.67.1.2" => 'STRING: "RCMG87654321"'),
);
$gets = $walked = $sets = array();
$walk_responses = $next_requests = array();
$next_response = false;
$next_error = '';
$closed = 0;
$fail_set = false;
$mode = isset($argv[1]) ? $argv[1] : '';
if (in_array($mode, array('--missing-pon', '--success', '--no-free-id', '--provision-fail', '--disabled-xgs', '--empty-xgs'), true)) {
    $db->olts = array(array('ID' => 1, 'IP_ADDRESS' => 'mock', 'RO' => 'mock', 'TYPE' => 'XGSPON'));
    if ($mode === '--empty-xgs') {
        $walk_responses[$xsn] = array(array('result' => false, 'error' => "Error in packet at '.$xsn': No Such Instance currently exists at this OID"));
        $next_response = array('.1.3.6.1.4.1.8886.2.3233.3.2.4.1.1.2686484481' => 'Gauge32: 2686484481');
    } elseif ($mode !== '--missing-pon') {
        $db->customers = array(array('ID' => 10, 'NAME' => 'Test', 'ADDRESS' => 'A', 'PHONE_NUMBER' => null,
            'PON_ONU_ID' => null, 'OLT' => null, 'PON_PORT' => null, 'SN' => 'RCMG12345678',
            'IP_ADDRESS' => null, 'SERVICE' => 1, 'AUTO' => 'YES', 'STATE' => $mode === '--disabled-xgs' ? 'NO' : 'YES', 'STATE_RF' => null, 'PORTS' => 1));
        $free_oid = $oids->get_pon_oid('gponPortMinOnuIndex', 'XGSPON') . '.2686517249';
        $fail_set = $mode === '--provision-fail';
    }
    register_shutdown_function(function () {
        if ($GLOBALS['mode'] === '--success') {
            $writes = $GLOBALS['db']->writes;
            echo count($writes) === 1 && strpos($writes[0][0], "STATE = 'YES'") !== false && count($GLOBALS['sets']) === 3
                ? "PROVISIONED_WITH_STATE\n" : "UNEXPECTED_PROVISIONING\n";
        } elseif ($GLOBALS['mode'] === '--provision-fail') {
            echo count($GLOBALS['db']->writes) === 1 && count($GLOBALS['sets']) === 1 ? "PARTIAL_CHANGE\n" : "UNEXPECTED_CHANGES\n";
        } else {
            echo !$GLOBALS['db']->writes && !$GLOBALS['sets'] ? "NO_CHANGES\n" : "UNEXPECTED_CHANGES\n";
        }
    });
    require dirname(__DIR__) . '/update_auto.php';
}
$db->olts = array(
    array('ID' => 1, 'IP_ADDRESS' => 'mock', 'RO' => 'mock', 'TYPE' => 'XGSPON'),
    array('ID' => 2, 'IP_ADDRESS' => 'mock', 'RO' => 'mock', 'TYPE' => 'XPON'),
    array('ID' => 3, 'IP_ADDRESS' => 'timeout', 'RO' => 'mock', 'TYPE' => 'GPON'),
);
$customer = new customers();
$rows = $customer->get_Illegal_onus(false, $errors);
check_auto($rows[1][0] === array('RCMG12345678', 1, 2, 'N/A', 'XGSPON'), 'XGS-PON index decoded incorrectly');
check_auto(count($rows[2]) === 2 && $rows[2][0][4] === 'EPON' && $rows[2][1][4] === 'GPON', 'XPON results were lost');
check_auto(!in_array($xtime, $walked, true) && count($gets) === 3, 'Automatic scan requested login times');
check_auto(count($errors) === 1 && strpos($errors[0], 'timeout') !== false && $closed === 3, 'Timeout not reported or session leaked');
$db->olts = array(array('ID' => 4, 'IP_ADDRESS' => 'mock', 'RO' => 'mock', 'TYPE' => 'XGSPON', 'CACHED_STATUS' => 'offline'));
$walkCount = count($walked);
$getCount = count($gets);
$closedCount = $closed;
$rows = $customer->get_Illegal_onus(false, $errors);
check_auto(!$rows && !$errors && count($walked) === $walkCount && count($gets) === $getCount &&
    $closed === $closedCount, 'Cached offline OLT was checked for illegal ONUs');
$db->olts = array(array('ID' => 1, 'IP_ADDRESS' => 'mock', 'RO' => 'mock', 'TYPE' => 'XGSPON'));
$rows = $customer->get_Illegal_onus(true, $errors);
check_auto($rows[1][0][3] === 'N/A' && !$errors, 'Zero-filled timestamp was not treated as unavailable');
$walks[$xtime][".$xtime.$suffix"] = 'Hex-STRING: 07 E8 02 1D 0A 0B 0C 00';
$rows = $customer->get_Illegal_onus(true, $errors);
check_auto($rows[1][0][3] === '2024-02-29,10:11:12', 'Valid login time was not decoded');
$walks[$xtime] = array();
$rows = $customer->get_Illegal_onus(true, $errors);
check_auto($rows[1][0][3] === 'N/A' && count($errors) === 1, 'Missing login row was not reported');
unset($walks[$xtime]);
$rows = $customer->get_Illegal_onus(true, $errors);
check_auto($rows[1][0][3] === 'N/A' && count($errors) === 1, 'Missing login column hid error or lost ONU');
$emptyError = "Error in packet at '.$xsn': No Such Instance currently exists at this OID";
$emptyWalk = array('result' => false, 'error' => $emptyError);
$walk_responses[$xsn] = array($emptyWalk);
$next_response = array('.1.3.6.1.4.1.8886.2.3233.3.2.4.1.1.2686484481' => 'Gauge32: 2686484481');
$next_error = '';
$rows = $customer->get_Illegal_onus(false, $errors);
check_auto(!$rows && !$errors && end($next_requests) === array($xsn), 'Confirmed empty XGS-PON column was reported as a failure');
$walk_responses[$xsn] = array($emptyWalk, array('result' => $walks[$xsn], 'error' => ''));
$next_response = array(".$xsn.$suffix" => 'STRING: "RCMG12345678"');
$rows = $customer->get_Illegal_onus(false, $errors);
check_auto(count($rows[1]) === 1 && !$errors, 'A row appearing after the first walk was not retried');
foreach (array(false, array(".$xsn" => 'INTEGER: 1'), array('.1.3.6.1.4.1.8886.2.3233.3.2.2.1.1' => 'INTEGER: 1'),
    array('.1.3.6.1.4294967296' => 'INTEGER: 1'), array('invalid' => 'INTEGER: 1')) as $badNext) {
    $walk_responses[$xsn] = array($emptyWalk);
    $next_response = $badNext;
    $next_error = $badNext === false ? 'GETNEXT timeout' : '';
    $rows = $customer->get_Illegal_onus(false, $errors);
    check_auto(!$rows && count($errors) === 1 && strpos($errors[0], 'No Such Instance') !== false, 'Ambiguous GETNEXT was treated as an empty table');
}
$walk_responses[$xsn] = array(array('result' => false, 'error' => 'walk timeout'));
$requestCount = count($next_requests);
$rows = $customer->get_Illegal_onus(false, $errors);
check_auto(count($errors) === 1 && strpos($errors[0], 'walk timeout') !== false && count($next_requests) === $requestCount, 'Unrelated walk error was hidden');
$walk_responses[$xsn] = array(array('result' => false, 'error' => "Error in packet at '.$xsn': No Such Object available on this agent at this OID"));
$rows = $customer->get_Illegal_onus(false, $errors);
check_auto(count($errors) === 1 && count($next_requests) === $requestCount, 'Unsupported column was treated as empty');
$db->olts = array(array('ID' => 2, 'IP_ADDRESS' => 'mock', 'RO' => 'mock', 'TYPE' => 'XPON'));
unset($walks[$esn]);
$rows = $customer->get_Illegal_onus(false, $errors);
check_auto(count($errors) === 1 && count($rows[2]) === 1 && $rows[2][0][4] === 'GPON', 'XPON scan stopped after EPON failure');

$db->queue = array(array('ID' => 1, 'SN' => 'FIRST'), array('ID' => 2, 'SN' => 'SECOND'));
$base = array('NAME' => 'Test', 'ADDRESS' => 'A', 'PHONE_NUMBER' => null, 'PON_ONU_ID' => 3, 'OLT' => 1,
    'PON_PORT' => 2, 'IP_ADDRESS' => null, 'SERVICE' => 1, 'AUTO' => 'YES', 'STATE' => 'YES',
    'STATE_RF' => null, 'PORTS' => 1);
$db->customers = array(
    $base + array('ID' => 10, 'SN' => 'FIRST'),
    $base + array('ID' => 20, 'SN' => 'SECOND'),
);
$errors = $customer->not_paid();
check_auto(!$errors && count($sets) === 2 && count($db->writes) === 4, 'NOT_PAID did not process both customers');
check_auto($db->writes[0][1][':id'] === 10 && $db->writes[2][1][':id'] === 20, 'NOT_PAID reused the wrong customer');
$db->writes = array();
$fail_set = true;
$errors = $customer->not_paid();
check_auto(count($errors) === 2 && !$db->writes, 'Failed SNMP disable removed pending entries or changed customers');
$fail_set = false;
$db->location_type = 'XGSPON';
$setCount = count($sets);
$errors = $customer->not_paid();
check_auto(count($errors) === 2 && !$db->writes && count($sets) === $setCount, 'Unsupported XGS-PON disable was attempted');
$db->location_type = 'EPON';
$repair = new customers();
$repair->setCustomer_id(10);
$repair->get_data_customer();
$repair->setOlt(1);
$repair->setPon_port(2);
$inventoryOid = $oids->get_pon_oid('onu_sn_oid', 'EPON');
$occupied = type2id(1, 2, 3);
$other = type2id(1, 2, 4);
$walks[$inventoryOid] = array(".$inventoryOid.$occupied" => 'Hex-STRING: AA BB 00 11 22 FF');
check_auto(strpos($repair->prepare_automatic_repair(1, 2), 'occupied') !== false, 'Occupied ONU ID was accepted');
$walks[$inventoryOid] = array(".$inventoryOid.$other" => 'Hex-STRING: AA BB 00 11 22 FF');
$free_oid = $oids->get_pon_oid('rcEponPONPortMinOnuIndex', 'EPON') . '.66';
$free_value = 'INTEGER: 4';
check_auto(strpos($repair->prepare_automatic_repair(1, 2), 'next free ID') !== false, 'Unconfirmed ONU ID was accepted');
$free_value = 'INTEGER: 3';
check_auto($repair->prepare_automatic_repair(1, 2) === null, 'Free ONU ID could not be repaired');
$walks[$inventoryOid] = array();
check_auto(strpos($repair->prepare_automatic_repair(1, 2), 'Unable to verify') !== false, 'Empty inventory was trusted');

$pipes = array();
$process = proc_open(array(PHP_BINARY, __FILE__, '--missing-pon'), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
check_auto(is_resource($process), 'Unable to launch automatic job test');
$output = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
check_auto($exitCode === 1 && strpos($output, 'NO_CHANGES') !== false && strpos($stderr, 'expected one PON mapping') !== false, 'Missing PON mapping was not blocked and reported');
$process = proc_open(array(PHP_BINARY, __FILE__, '--empty-xgs'), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
check_auto(is_resource($process), 'Unable to launch empty-table job test');
$output = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
check_auto($exitCode === 0 && strpos($output, 'NO_CHANGES') !== false && strpos($stderr, 'Illegal ONU scan') === false, 'Confirmed empty table caused the job to fail');
$process = proc_open(array(PHP_BINARY, __FILE__, '--success'), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
check_auto(is_resource($process), 'Unable to launch successful automatic job test');
$output = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
check_auto($exitCode === 0 && strpos($output, 'PROVISIONED_WITH_STATE') !== false, 'Automatic provisioning failed: ' . $stderr . $output);
foreach (array('--no-free-id' => 'NO_CHANGES', '--provision-fail' => 'PARTIAL_CHANGE', '--disabled-xgs' => 'NO_CHANGES') as $scenario => $expected) {
    $process = proc_open(array(PHP_BINARY, __FILE__, $scenario), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    check_auto(is_resource($process), 'Unable to launch failure scenario');
    $output = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    check_auto($exitCode === 1 && strpos($output, $expected) !== false && strpos($stderr, 'Automatic update: customer 10:') !== false,
        'Automatic failure was not blocked or reported: ' . $stderr . $output);
}
echo "Automatic update mock tests passed.\n";
