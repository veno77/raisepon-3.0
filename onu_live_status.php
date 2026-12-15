<?php
require_once __DIR__ . '/common.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function live_status_response($status, $message, $httpStatus = 200) {
    http_response_code($httpStatus);
    echo json_encode(array(
        'status' => $status,
        'message' => $message,
        'checked_at' => date('Y-m-d H:i:s P'),
    ));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    live_status_response('unknown', 'Use POST to check live status.', 405);
}

$customerId = filter_input(INPUT_POST, 'customer_id', FILTER_VALIDATE_INT);
if ($customerId === false || $customerId === null || $customerId < 1) {
    live_status_response('unknown', 'Invalid ONU ID.', 400);
}

session_write_close();
require_once __DIR__ . '/dbconnect.php';
require_once __DIR__ . '/classes/snmp_class.php';

try {
    $stmt = $db->prepare(
        'SELECT INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO,
            OLT_STATUS_CACHE.STATUS AS CACHED_OLT_STATUS,
            PON.SLOT_ID, PON.PORT_ID, CUSTOMERS.PON_ONU_ID, CARDS_MODEL.PON_TYPE
         FROM CUSTOMERS
         LEFT JOIN OLT ON CUSTOMERS.OLT = OLT.ID
         LEFT JOIN OLT_STATUS_CACHE ON OLT.ID = OLT_STATUS_CACHE.OLT_ID
         LEFT JOIN PON ON CUSTOMERS.PON_PORT = PON.ID
         LEFT JOIN CARDS_MODEL ON PON.CARDS_MODEL_ID = CARDS_MODEL.ID
         WHERE CUSTOMERS.ID = :id'
    );
    $stmt->execute(array(':id' => $customerId));
    $onu = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Live ONU status lookup failed: ' . $e->getMessage());
    live_status_response('unknown', 'Unable to load ONU configuration.', 500);
}

if (!$onu) {
    live_status_response('unknown', 'ONU not found.', 404);
}

if ($onu['CACHED_OLT_STATUS'] === 'offline') {
    live_status_response('unknown', 'The OLT is offline. Live status was not requested.', 503);
}

$slot = filter_var($onu['SLOT_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 31)));
$port = filter_var($onu['PORT_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 63)));
$onuId = filter_var($onu['PON_ONU_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 65535)));
if (!$onu['IP_ADDRESS'] || !is_string($onu['RO']) || $onu['RO'] === '' || $slot === false || $port === false || $onuId === false
    || !in_array($onu['PON_TYPE'], array('GPON', 'EPON', 'XGSPON'), true)) {
    live_status_response('unknown', 'ONU or OLT configuration is incomplete.', 422);
}
if (!class_exists('SNMP')) {
    error_log('Live ONU status check failed: PHP SNMP extension is unavailable.');
    live_status_response('unknown', 'SNMP is unavailable on the server.', 503);
}

$snmpOids = new snmp_oid();
$oid = $snmpOids->get_pon_oid('onu_status_oid', $onu['PON_TYPE']) . '.' . type2id($slot, $port, $onuId);
try {
    $session = new SNMP(SNMP::VERSION_2C, $onu['IP_ADDRESS'], $onu['RO'], 2000000, 2);
    $session->valueretrieval = SNMP_VALUE_PLAIN;
    $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
    $session->quick_print = true;
    $session->enum_print = true;
    $value = @$session->get($oid);
    $session->close();
} catch (SNMPException $e) {
    error_log('Live ONU status SNMP request failed for customer ' . $customerId . ': ' . $e->getMessage());
    live_status_response('unknown', 'Unable to read status from the OLT.', 502);
}

$statuses = array('1' => 'online', '2' => 'pending', '3' => 'offline');
if ($value === false || !isset($statuses[(string) $value])) {
    error_log('Live ONU status SNMP request returned no valid status for customer ' . $customerId . '.');
    live_status_response('unknown', 'The OLT did not return a valid ONU status.', 502);
}

live_status_response($statuses[(string) $value], '');
