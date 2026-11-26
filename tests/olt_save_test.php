<?php
// Run without the SNMP extension: php tests/olt_save_test.php
if (class_exists('SNMP')) {
    echo "OLT save mock skipped: SNMP extension is loaded.\n";
    exit;
}

if (!class_exists('SNMP')) {
    class SNMP {
        const VERSION_2C = 2;
        public static $sessions = array();
        public static $setResult = true;
        public static $error = '';
        public $timeout;
        public $retries;
        public $request;

        public function __construct($version, $host, $community, $timeout = null, $retries = null) {
            $this->timeout = $timeout;
            $this->retries = $retries;
            self::$sessions[] = $this;
        }

        public function set($oid, $type, $value) {
            $this->request = array($oid, $type, $value);
            return self::$setResult;
        }

        public function getError() {
            return self::$error;
        }
    }
}

require_once dirname(__DIR__) . '/classes/olt_class.php';

class OltSaveStatement {
    private $fetched = false;
    public function execute($values) {}
    public function fetch($mode = null) {
        if ($this->fetched) {
            return false;
        }
        $this->fetched = true;
        return array(
            'ID' => 1,
            'NAME' => 'Test OLT',
            'IP_ADDRESS' => '192.0.2.1',
            'RO' => 'read',
            'RW' => 'write',
            'MODEL' => 1,
            'BACKUP_ID' => null,
            'TYPE' => $GLOBALS['oltType'],
        );
    }
}

class OltSaveDatabase {
    public function prepare($sql) {
        return new OltSaveStatement();
    }
}

function check_olt_save($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$connection = (new ReflectionClass('db_connect'))->newInstanceWithoutConstructor();
$connection->db = new OltSaveDatabase();
$instance = new ReflectionProperty('db_connect', 'instance');
$instance->setAccessible(true);
$instance->setValue(null, $connection);

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array('olt_id' => '1');
foreach (array(
    'GPON' => array('1.3.6.1.4.1.8886.1.2.1.1.0', '2'),
    'XGSPON' => array('1.3.6.1.4.1.8886.2.1.1.34.0', '1'),
) as $type => $request) {
    $GLOBALS['oltType'] = $type;
    SNMP::$setResult = true;
    SNMP::$error = '';
    $olt = new olt();
    check_olt_save($olt->save_olt() === null, $type . ' save should succeed');
    $session = end(SNMP::$sessions);
    check_olt_save($session->timeout === 5000000 && $session->retries === 2, 'Unexpected SNMP SET timeout/retries');
    check_olt_save($session->request === array($request[0], 'i', $request[1]), 'Incorrect configuration-save SET');
}

SNMP::$setResult = false;
SNMP::$error = 'No response from 192.0.2.1';
$olt = new olt();
$error = $olt->save_olt();
check_olt_save(strpos($error, 'No response from 192.0.2.1') !== false &&
    strpos($error, 'verify the OLT before retrying') !== false, 'SNMP SET timeout was not reported safely');

echo "OLT save mock tests passed.\n";
