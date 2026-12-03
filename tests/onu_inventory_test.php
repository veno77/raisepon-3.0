<?php
// Run with: php tests/onu_inventory_test.php
require_once dirname(__DIR__) . '/common.php';
require_once dirname(__DIR__) . '/classes/onu_inventory.php';

function expect_inventory($actual, $expected) {
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected result: ' . var_export($actual, true) . ' expected ' . var_export($expected, true));
    }
}

$index = type2id(1, 2, 7);
$oid = '1.2.3';
$gpon = inventory_parse_walk($oid, 'GPON', array('.1.2.3.' . $index => 'STRING: "RcMg12345678"'));
$epon = inventory_parse_walk($oid, 'EPON', array('.1.2.3.' . $index => 'Hex-STRING: aa bb 00 11 22 ff'));
expect_inventory($gpon[$index], 'RCMG12345678');
expect_inventory($epon[$index], 'AABB001122FF');
expect_inventory(inventory_identity('aa:bb:00:11:22:ff', 'EPON'), 'AABB001122FF');
expect_inventory(inventory_identity('invalid', 'EPON'), null);
foreach (array('No Such Instance currently exists at this OID', 'Hex-STRING: 123') as $bad) {
    try {
        inventory_parse_walk($oid, 'EPON', array('.1.2.3.' . $index => $bad));
        throw new LogicException('Invalid SNMP data was accepted.');
    } catch (RuntimeException $expected) {
    }
}
try {
    inventory_parse_walk($oid, 'GPON', array('.1.2.3.12.3' => 'STRING: "RCMG12345678"'));
    throw new LogicException('Invalid index was accepted.');
} catch (RuntimeException $expected) {
}

$row = array('OLT_ID' => 1, 'PON_ID' => 2, 'PON_OLT_ID' => 1, 'SLOT_ID' => 1, 'PORT_ID' => 2, 'PON_ONU_ID' => 7, 'PON_TYPE' => 'GPON', 'SN' => 'rcmg12345678');
$cache = array('SCANNED_AT' => date('Y-m-d H:i:s'), 'LAST_ERROR' => null, 'snapshot' => array('GPON' => $gpon));
expect_inventory(inventory_sync_result($row, $cache)[0], 'OK');
$row['SN'] = 'another';
expect_inventory(inventory_sync_result($row, $cache)[0], 'Mismatch');
$row['PON_ONU_ID'] = 8;
expect_inventory(inventory_sync_result($row, $cache)[0], 'Missing on OLT');
expect_inventory(inventory_sync_result($row, null)[0], 'Unknown');
$row['PON_ID'] = null;
expect_inventory(inventory_sync_result($row, $cache)[0], 'Not assigned');
$row['PON_ID'] = 2;
$cache['LAST_ERROR'] = 'scan failed';
if (strpos(inventory_sync_result($row, $cache)[1], '(stale)') === false) {
    throw new RuntimeException('A failed scan must mark the previous snapshot stale.');
}
$row['PON_OLT_ID'] = 3;
expect_inventory(inventory_sync_result($row, $cache)[0], 'Unknown');

$eponIndex = type2id(3, 1, 2);
$eponSnapshot = inventory_parse_walk(
    $oid,
    'EPON',
    array('.' . $oid . '.' . $eponIndex => 'Hex-STRING: 54 76 B2 D2 EA 4F')
);
$eponRow = array(
    'OLT_ID' => 1, 'PON_ID' => 2, 'PON_OLT_ID' => 1,
    'SLOT_ID' => 3, 'PORT_ID' => 1, 'PON_ONU_ID' => 2,
    'PON_TYPE' => 'EPON', 'SN' => '5476b2d2ea4f',
);
$eponCache = array(
    'SCANNED_AT' => date('Y-m-d H:i:s'),
    'LAST_ERROR' => null,
    'snapshot' => array('EPON' => $eponSnapshot),
);
expect_inventory(inventory_sync_result($eponRow, $eponCache)[0], 'OK');
$eponRow['SN'] = '5476B2D2EA40';
expect_inventory(inventory_sync_result($eponRow, $eponCache)[0], 'Mismatch');

$customers = array(
    array('ID' => '1', 'SN' => 'RCMG12345678', 'OLT_ID' => 1, 'SLOT_ID' => 1, 'PORT_ID' => 2, 'PON_ONU_ID' => 7, 'PON_TYPE' => 'GPON'),
    array('ID' => '2', 'SN' => 'OTHER', 'OLT_ID' => 2, 'SLOT_ID' => 1, 'PORT_ID' => 2, 'PON_ONU_ID' => 8, 'PON_TYPE' => 'GPON'),
);
$indexes = inventory_customer_indexes($customers);
$eponCustomers = array(array(
    'ID' => '4', 'SN' => '5476:b2:d2:ea:4f', 'OLT_ID' => 1,
    'SLOT_ID' => 3, 'PORT_ID' => 1, 'PON_ONU_ID' => 2, 'PON_TYPE' => 'EPON',
));
expect_inventory(
    inventory_classify(
        'EPON', '5476B2D2EA4F', 1, 3, 1, 2,
        inventory_customer_indexes($eponCustomers), false
    ),
    'OK'
);
expect_inventory(inventory_classify('GPON', 'RCMG12345678', 1, 1, 2, 7, $indexes, false), 'OK');
expect_inventory(inventory_classify('GPON', 'NEW', 1, 1, 2, 8, $indexes, false), 'Missing from database');
expect_inventory(inventory_classify('GPON', 'OTHER', 1, 1, 2, 8, $indexes, false), 'Location conflict');
expect_inventory(inventory_classify('GPON', 'NEW', 1, 1, 2, 7, $indexes, false), 'Serial mismatch');
expect_inventory(inventory_classify('GPON', 'NEW', 1, 1, 2, 8, $indexes, true), 'Duplicate');
expect_inventory(inventory_related_customers('GPON', 'OTHER', 1, 1, 2, 7, $indexes), array('2', '1'));
$customers[0]['PON_TYPE'] = 'XGSPON';
expect_inventory(inventory_classify('GPON', 'RCMG12345678', 1, 1, 2, 7, inventory_customer_indexes($customers), false), 'Location conflict');
$customers[0]['PON_TYPE'] = 'GPON';
$customers[] = array('ID' => '3', 'SN' => 'rcmg12345678', 'OLT_ID' => null, 'SLOT_ID' => null, 'PORT_ID' => null, 'PON_ONU_ID' => null);
expect_inventory(inventory_classify('GPON', 'RCMG12345678', 1, 1, 2, 7, inventory_customer_indexes($customers), false), 'Duplicate');
expect_inventory(inventory_decode_snapshot(json_encode(array('GPON' => $gpon))), array('GPON' => $gpon));

class InventoryWorkbenchFixture {
    public function getSubmit() { return 'SEARCH'; }
    public function build_table() { return $GLOBALS['workbenchRows']; }
    public function getInventorySnapshots(array $ids) { return array(1 => $GLOBALS['workbenchCache']); }
}
function e($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function js($value) { return e(json_encode((string) $value)); }
$workbenchRows = array(array(
    'ID' => 1, 'NAME' => 'Test', 'ADDRESS' => '', 'SERVICE_NAME' => '', 'SN' => 'OTHER',
    'OLT_ID' => 1, 'OLT_NAME' => 'OLT', 'PON_ID' => 2, 'PON_OLT_ID' => 1,
    'SLOT_ID' => 1, 'PORT_ID' => 2, 'PON_ONU_ID' => 7, 'PON_TYPE' => 'GPON',
    'DIST' => null, 'CACHED_STATUS' => '3', 'CACHED_OFFLINE_REASON' => null,
    'CACHED_RX_POWER' => null, 'STATUS_POLLED_AT' => null,
));
$workbenchCache = $cache;
$index_obj = new InventoryWorkbenchFixture();
$user_class = 0;
$isPartialRequest = true;
ob_start();
require dirname(__DIR__) . '/onu_workbench.php';
$html = ob_get_clean();
if (strpos($html, 'data-sort-key="sync">SYNC</button>') === false
    || strpos($html, '>Mismatch</span>') === false
    || strpos($html, 'OLT: RCMG12345678') === false
    || strpos($html, '(stale)') === false) {
    throw new RuntimeException('Workbench did not render the cached SYNC mismatch.');
}

echo "ONU inventory tests passed.\n";
