<?php
// Run without the SNMP extension: php tests/onu_inventory_scan_test.php
if (class_exists('SNMP')) {
    echo "ONU inventory scan mock skipped: SNMP extension is loaded.\n";
    exit;
}
define('SNMP_VALUE_LIBRARY', 0);
define('SNMP_OID_OUTPUT_NUMERIC', 0);
class snmp_oid {
    public function get_pon_oid($name, $type) { return $type === 'EPON' ? '1.2.4' : '1.2.3'; }
}
if (!class_exists('SNMP')) {
    class SNMP {
        const VERSION_2C = 1;
        public $valueretrieval;
        public $oid_output_format;
        public $quick_print;
        public function __construct($version, $ip, $community, $timeout, $retries) {}
        public function walk($oid) {
            return $GLOBALS['walks'][$oid];
        }
        public function getErrno() { return $GLOBALS['errno']; }
        public function close() { $GLOBALS['closed']++; }
    }
}
require_once dirname(__DIR__) . '/common.php';
require_once dirname(__DIR__) . '/classes/onu_inventory.php';
$index = type2id(1, 2, 7);
$walks = array(
    '1.2.3' => array('.1.2.3.' . $index => 'STRING: "RCMG12345678"'),
    '1.2.4' => array('.1.2.4.' . $index => 'Hex-STRING: AA BB 00 11 22 FF'),
);
$errno = 0;
$closed = 0;
$snapshot = inventory_scan_olt('127.0.0.1', 'test', array('GPON', 'EPON'));
if ($snapshot['GPON'][$index] !== 'RCMG12345678' || $snapshot['EPON'][$index] !== 'AABB001122FF' || $closed !== 2) {
    throw new RuntimeException('Scan did not collect both PON types.');
}
$errno = 1;
try {
    inventory_scan_olt('127.0.0.1', 'test', array('GPON'));
    throw new LogicException('A partial SNMP failure was accepted.');
} catch (RuntimeException $expected) {
}
if ($closed !== 3) {
    throw new RuntimeException('Failed scan did not close the SNMP session.');
}
$errno = 0;
$walks['1.2.3'] = false;
try {
    inventory_scan_olt('127.0.0.1', 'test', array('GPON'));
    throw new LogicException('A failed walk was accepted.');
} catch (RuntimeException $expected) {
}
$walks['1.2.3'] = array();
try {
    inventory_scan_olt('127.0.0.1', 'test', array('GPON'));
    throw new LogicException('An ambiguous empty walk was accepted.');
} catch (RuntimeException $expected) {
}
echo "ONU inventory scan tests passed.\n";
