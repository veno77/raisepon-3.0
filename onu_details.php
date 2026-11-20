<?php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/dbconnect.php';

$customer_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($customer_id === false || $customer_id === null || $customer_id < 1) {
    http_response_code(400);
    exit('Invalid ONU ID.');
}

try {
    $stmt = $db->prepare(
        'SELECT CUSTOMERS.ID, CUSTOMERS.NAME, CUSTOMERS.SN,
                CUSTOMERS.PON_ONU_ID, OLT.NAME AS OLT_NAME,
                INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS,
                OLT.RO, OLT.RW, OLT_MODEL.TYPE,
                PON.PORT_ID, PON.SLOT_ID
         FROM CUSTOMERS
         LEFT JOIN OLT ON CUSTOMERS.OLT = OLT.ID
         LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID
         LEFT JOIN PON ON CUSTOMERS.PON_PORT = PON.ID
         WHERE CUSTOMERS.ID = :id'
    );
    $stmt->execute(array(':id' => $customer_id));
    $onu = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('ONU detail lookup failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load ONU details.');
}

if (!$onu) {
    http_response_code(404);
    exit('ONU not found.');
}
$idArgument = raisepon_escape(json_encode((string) $customer_id, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT));
?>
<body onload="getPage(<?php echo $idArgument; ?>, 'info')">
<?php require_once __DIR__ . '/navigation.php'; ?>
<div class="container">
    <div class="page-header">
        <h2><?php echo raisepon_escape($onu['OLT_NAME']); ?> &raquo;
            <?php echo raisepon_escape($onu['NAME']); ?>
            <?php echo raisepon_escape($onu['SLOT_ID']); ?>/<?php echo raisepon_escape($onu['PORT_ID']); ?>/<?php echo raisepon_escape($onu['PON_ONU_ID']); ?>
            SN: <?php echo raisepon_escape($onu['SN']); ?> Statistics</h2>
    </div>
    <nav id="navbar2" aria-label="ONU details">
        <ul class="nav nav-tabs">
            <li class="active"><a href="#info" onclick="getPage(<?php echo $idArgument; ?>, 'info'); return false;">Info</a></li>
            <li><a href="#ports" onclick="getPage(<?php echo $idArgument; ?>, 'ports'); return false;">Ports</a></li>
            <li><a href="#graphs" onclick="getPage(<?php echo $idArgument; ?>, 'graphs'); return false;">Graphs</a></li>
            <li><a href="#history" onclick="getPage(<?php echo $idArgument; ?>, 'history'); return false;">History</a></li>
        </ul>
    </nav>
    <div id="output" class="rp-card" aria-live="polite"></div>
</div>
</body>
</html>
