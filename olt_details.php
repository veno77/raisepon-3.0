<?php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/dbconnect.php';

$olt_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($olt_id === false || $olt_id === null || $olt_id < 1) {
    http_response_code(400);
    exit('Invalid OLT ID.');
}

try {
    $stmt = $db->prepare(
        'SELECT OLT.ID, OLT.NAME AS OLT_NAME, OLT.MODEL,
                INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS,
                OLT.RO, OLT.RW, OLT_MODEL.TYPE
         FROM OLT
         LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID
         WHERE OLT.ID = :id'
    );
    $stmt->execute(array(':id' => $olt_id));
    $olt = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('OLT detail lookup failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load OLT details.');
}

if (!$olt) {
    http_response_code(404);
    exit('OLT not found.');
}
$idArgument = raisepon_escape(json_encode((string) $olt_id, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT));
?>
<body onload="getOltPage(<?php echo $idArgument; ?>, 'info')">
<?php require_once __DIR__ . '/navigation.php'; ?>
<div class="container">
    <div class="page-header">
        <h2><?php echo raisepon_escape($olt['OLT_NAME']); ?> &raquo; <?php echo raisepon_escape($olt['IP_ADDRESS']); ?> Statistics</h2>
    </div>
    <nav id="navbar2" aria-label="OLT details">
        <ul class="nav nav-tabs">
            <li class="active"><a href="#info" onclick="getOltPage(<?php echo $idArgument; ?>, 'info'); return false;">Info</a></li>
            <li><a href="#ports" onclick="getOltPage(<?php echo $idArgument; ?>, 'ports'); return false;">Ports</a></li>
            <li><a href="#graphs" onclick="getOltPage(<?php echo $idArgument; ?>, 'graphs'); return false;">Graphs</a></li>
        </ul>
    </nav>
    <div id="output" class="rp-card" aria-live="polite"></div>
</div>
</body>
</html>
