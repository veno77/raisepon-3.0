<?php
// Run without the SNMP extension: php tests/customer_service_test.php
if (class_exists('SNMP')) {
    echo "Customer service mock skipped: SNMP extension is loaded.\n";
    exit;
}
define('SNMP_VALUE_LIBRARY', 0);
define('SNMP_VALUE_PLAIN', 0);
function snmp_set_valueretrieval($value) {}
if (!class_exists('SNMP')) {
class SNMP {
    const VERSION_2C = 1;
    public $valueretrieval;
    public $quick_print;
    public function __construct($version, $ip, $community, $timeout = null, $retries = null) {}
    public function get($oid) { return $GLOBALS['serial_response']; }
    public function getError() { return ''; }
    public function set($oid, $type, $value) {
        $GLOBALS['sets'][] = array($oid, $type, $value);
        return count($GLOBALS['sets']) !== $GLOBALS['fail_set'];
    }
    public function close() {}
}
}
require_once dirname(__DIR__) . '/classes/customers_class.php';

class MockResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function fetch($mode = null) { return array_shift($this->rows) ?: false; }
    public function fetchColumn() { return false; }
    public function rowCount() { return count($this->rows); }
}
class MockStatement {
    private $db;
    private $sql;
    private $result;
    public function __construct($db, $sql) { $this->db = $db; $this->sql = $sql; }
    public function execute($params) { $this->result = $this->db->query($this->sql); }
    public function fetch($mode = null) { return $this->result->fetch($mode); }
    public function fetchColumn() { return $this->result->fetchColumn(); }
}
class MockDatabase {
    public $current;
    public $type;
    public $transaction = false;
    public $backup;
    public function prepare($sql) { return new MockStatement($this, $sql); }
    public function beginTransaction() { $this->backup = $this->current; $this->transaction = true; }
    public function inTransaction() { return $this->transaction; }
    public function rollBack() { $this->current = $this->backup; $this->transaction = false; }
    public function commit() { $this->transaction = false; }
    public function query($sql) {
        if (strpos($sql, 'SELECT SERVICE, OLT, PON_PORT, PON_ONU_ID, SN FROM CUSTOMERS') !== false) {
            return new MockResult(array($this->current));
        }
        if (strpos($sql, 'SELECT LINE_PROFILE.LINE_PROFILE_ID') !== false) {
            return new MockResult(array(array('LINE_PROFILE_ID' => 3, 'SERVICE_PROFILE_ID' => 5)));
        }
        if (strpos($sql, 'FROM OLT JOIN PON') !== false) {
            return new MockResult(array(array('IP_ADDRESS' => '127.0.0.1', 'RO' => 'mock', 'RW' => 'mock', 'SLOT_ID' => 1, 'PORT_ID' => 2, 'PON_TYPE' => $this->type)));
        }
        if (strpos($sql, 'UPDATE CUSTOMERS SET NAME') !== false) {
            preg_match("/SERVICE = (NULL|'[0-9]+')/", $sql, $match);
            $this->current['SERVICE'] = $match[1] === 'NULL' ? null : trim($match[1], "'");
            return new MockResult(array());
        }
        if (strpos($sql, 'SELECT INET_NTOA(IP_ADDRESS) as IP_ADDRESS, RW from OLT') !== false) {
            return new MockResult(array(array('IP_ADDRESS' => '127.0.0.1', 'RW' => 'mock')));
        }
        if (strpos($sql, 'SELECT PORT_ID, SLOT_ID, CARDS_MODEL.PON_TYPE from PON') !== false) {
            return new MockResult(array(array('PORT_ID' => 2, 'SLOT_ID' => 1, 'PON_TYPE' => $this->type)));
        }
        if (strpos($sql, 'SELECT CUSTOMERS.ID as C_ID') !== false) {
            return new MockResult(array(array(
                'C_ID' => 1, 'NAME' => 'Test', 'SN' => $this->current['SN'], 'STATE' => 'YES',
                'STATE_RF' => null, 'AUTO' => 'NO', 'PON_ONU_ID' => 7, 'IP_ADDRESS' => '127.0.0.1',
                'RW' => 'mock', 'PORT_ID' => 2, 'SLOT_ID' => 1, 'PON_TYPE' => $this->type,
                'PORTS' => 1, 'LINE_PROFILE_ID' => $this->current['SERVICE'] === null ? null : 3,
                'SERVICE_PROFILE_ID' => $this->current['SERVICE'] === null ? null : 5,
            )));
        }
        if (strpos($sql, 'OLT_IP_POOLS') !== false || strpos($sql, 'SELECT 1 FROM CUSTOMERS') !== false
            || strpos($sql, 'SELECT UNI_PORT_ID') !== false) {
            return new MockResult(array());
        }
        throw new RuntimeException('Unexpected mock query: ' . $sql);
    }
}
class MockCustomer extends customers {
    public $deleted = 0;
    public $added = 0;
    public $state_updates = 0;
    public function delete_onu_via_snmp() { $this->deleted++; return $GLOBALS['delete_error']; }
    public function add_onu_via_snmp($sn) {
        $this->added++;
        $type = new ReflectionProperty('customers', 'pon_type');
        $type->setAccessible(true);
        $type->setValue($this, $GLOBALS['db']->type);
        return $GLOBALS['add_error'];
    }
    public function set_state() { $this->state_updates++; return $GLOBALS['state_error']; }
    public function set_name() { return null; }
}
function check($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function make_customer($type, $service, $reapply = false, $state = 'YES') {
    global $db, $serial_response, $delete_error, $add_error, $state_error;
    $db->type = $type;
    $db->current = array('SERVICE' => '1', 'OLT' => '1', 'PON_PORT' => '2', 'PON_ONU_ID' => '7', 'SN' => $type === 'EPON' ? 'AABB001122FF' : 'RCMG12345678');
    $serial_response = $type === 'EPON' ? 'Hex-STRING: AA BB 00 11 22 FF' : 'STRING: "RCMG12345678"';
    $delete_error = $add_error = $state_error = null;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = array('customers_id' => '1', 'name' => 'Test', 'sn' => $db->current['SN'], 'olt' => '1',
        'old_olt' => '1', 'pon_port' => '2', 'old_pon_port' => '2', 'old_pon_onu_id' => '7',
        'service' => $service, 'state' => $state, 'old_state' => $state, 'onu_ip_address' => 'NULL');
    if ($reapply) { $_POST['reapply_service'] = 'YES'; }
    return new MockCustomer();
}
$db = new MockDatabase();
$connection = (new ReflectionClass('db_connect'))->newInstanceWithoutConstructor();
$connection->db = $db;
$instance = new ReflectionProperty('db_connect', 'instance');
$instance->setAccessible(true);
$instance->setValue(null, $connection);
$sets = array();
$fail_set = 0;

foreach (array('EPON', 'GPON', 'XGSPON') as $type) {
    $customer = make_customer($type, '2');
    check($customer->edit_customer() === null, "$type service change failed");
    check($customer->deleted === 1 && $customer->added === 1 && $db->current['SERVICE'] === '2', "$type was not reprovisioned");
    check($customer->state_updates === ($type === 'GPON' ? 1 : 0), "$type state restoration is incorrect");
    check(strpos($customer->getService_update_status(), 'selected service profiles') !== false, "$type status missing");
}
$customer = make_customer('XGSPON', '1');
$customer->setService('1');
check($customer->edit_customer() === null && $customer->deleted === 0, 'Unchanged service recreated ONU');
$customer = make_customer('XGSPON', '1', true);
check($customer->edit_customer() === null && $customer->deleted === 1, 'Reapply did not recreate ONU');
$customer = make_customer('XGSPON', '');
check($customer->edit_customer() === null && $db->current['SERVICE'] === null, 'Blank service failed');
check(strpos($customer->getService_update_status(), 'without supplying') !== false, 'Blank service status missing');
$customer = make_customer('XGSPON', '2');
$serial_response = 'STRING: "OTHER"';
check(strpos($customer->edit_customer(), 'does not match') !== false && $customer->deleted === 0, 'Serial mismatch was not blocked');
$customer = make_customer('XGSPON', '2');
$db->current['PON_ONU_ID'] = null;
check(strpos($customer->edit_customer(), 'Cannot verify') !== false && $customer->deleted === 0, 'Missing ONU index was not blocked');
$customer = make_customer('XGSPON', '2', false, 'NO');
check(strpos($customer->edit_customer(), 'disabled XGSPON') !== false && $customer->deleted === 0, 'Disabled XGSPON was not blocked');
foreach (array('delete_error', 'add_error') as $failure) {
    $customer = make_customer('XGSPON', '2');
    $GLOBALS[$failure] = 'Simulated failure.';
    check(strpos($customer->edit_customer(), 'rolled back') !== false, "$failure was not reported");
    check($db->current['SERVICE'] === '1' && !$db->inTransaction(), "$failure did not roll back");
}
$customer = make_customer('GPON', '2');
$state_error = 'Simulated state failure.';
check(strpos($customer->edit_customer(), 'rolled back') !== false && $db->current['SERVICE'] === '1', 'GPON state failure was not rolled back');
$customer = make_customer('GPON', '2', false, 'NO');
check($customer->edit_customer() === null && $customer->state_updates === 1, 'Disabled GPON state was not restored');

foreach (array('EPON', 'GPON', 'XGSPON') as $type) {
    foreach (array('1', '') as $service) {
        make_customer($type, $service);
        $db->current['SERVICE'] = $service === '' ? null : '1';
        $sets = array();
        $customer = new customers();
        check($customer->delete_onu_via_snmp() === null, "$type removal failed");
        check($customer->add_onu_via_snmp($db->current['SN']) === null, "$type creation failed");
        $oids = new snmp_oid();
        $rowOid = $oids->get_pon_oid('row_status_oid', $type);
        check(strpos($sets[0][0], $rowOid . '.') === 0 && $sets[0][2] === '6', "$type removal OID or value is incorrect");
        if ($type === 'XGSPON') {
            check($sets[1][0][0] === $sets[0][0] && $sets[1][2] === array('4'), 'XGSPON row creation is incorrect');
            check(end($sets[2][2]) === '1', 'XGSPON activation is incorrect');
        }
        $profileOid = $oids->get_pon_oid('service_profile_oid', $type);
        $usedProfile = false;
        foreach ($sets as $set) {
            foreach ((array) $set[0] as $oid) {
                if (strpos($oid, $profileOid . '.') === 0) { $usedProfile = true; }
            }
        }
        check($usedProfile === ($service !== ''), "$type profile OID selection is incorrect");
        check(count($sets) === ($type === 'XGSPON' ? 3 : 2), "$type creation sequence is incorrect");
    }
    make_customer($type, '2');
    $sets = array();
    $fail_set = 1;
    $customer = new customers();
    check(strpos($customer->delete_onu_via_snmp(), 'removal failed') !== false, "$type removal failure was not reported");
    $sets = array();
    check(strpos($customer->add_onu_via_snmp($db->current['SN']), 'failed') !== false, "$type creation failure was not reported");
    if ($type === 'XGSPON') {
        $sets = array();
        $fail_set = 2;
        check(strpos($customer->add_onu_via_snmp($db->current['SN']), 'failed') !== false, 'XGSPON activation failure was not reported');
    }
    $fail_set = 0;
}
echo "Customer service mock tests passed.\n";
