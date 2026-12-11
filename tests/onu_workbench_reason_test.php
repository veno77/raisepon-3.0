<?php
// Run with: php tests/onu_workbench_reason_test.php
class WorkbenchReasonFixture {
    public $submit = 'SEARCH';
    public function getSubmit() { return $this->submit; }
    public function build_table() { return $GLOBALS['rows']; }
    public function getOlt_id() { return 1; }
    public function getPon_id() { return 1; }
    public function getInventorySnapshots(array $ids) { return array(); }
}

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function js($value) {
    return e(json_encode((string) $value));
}

$cases = array(
    array('GPON', '3'),
    array('EPON', '3'),
    array('XGSPON', '6'),
);
$rows = array();
foreach ($cases as $index => $case) {
    $rows[] = array(
        'ID' => 1, 'NAME' => 'Test ONU', 'ADDRESS' => '', 'SERVICE_NAME' => '',
        'SN' => 'test', 'OLT_NAME' => 'OLT', 'SLOT_ID' => 1, 'PORT_ID' => 1,
        'PON_ONU_ID' => 1, 'PON_ID' => null, 'PON_TYPE' => $case[0],
        'DIST' => null, 'CACHED_STATUS' => '3', 'CACHED_OFFLINE_REASON' => $case[1],
        'CACHED_RX_POWER' => null, 'STATUS_POLLED_AT' => null,
    );
}
$index_obj = new WorkbenchReasonFixture();
$user_class = 0;
$isPartialRequest = true;
ob_start();
require dirname(__DIR__) . '/onu_workbench.php';
$html = ob_get_clean();
if (strpos($html, 'data-label="Offline reason"') !== false || strpos($html, 'data-sort-key="reason"') !== false) {
    throw new RuntimeException('Offline reason is still shown in the workbench.');
}
echo "Workbench offline-reason tests passed.\n";
