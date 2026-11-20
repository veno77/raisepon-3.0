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
        'SELECT OLT.ID, OLT.NAME AS OLT_NAME, OLT.MODEL, OLT_MODEL.NAME AS MODEL_NAME,
                INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS,
            OLT.RO, OLT.RW, OLT_MODEL.TYPE,
            OLT_STATUS_CACHE.STATUS AS CACHED_STATUS,
            OLT_STATUS_CACHE.TEMPERATURE, OLT_STATUS_CACHE.CPU_LOAD,
            OLT_STATUS_CACHE.UPTIME_TICKS, OLT_STATUS_CACHE.POLLED_AT
         FROM OLT
         LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID
         LEFT JOIN OLT_STATUS_CACHE ON OLT.ID = OLT_STATUS_CACHE.OLT_ID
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
<?php
$cachedStatus = isset($olt['CACHED_STATUS']) ? $olt['CACHED_STATUS'] : 'unknown';
$statusClass = $cachedStatus === 'online' ? 'online' : ($cachedStatus === 'offline' ? 'offline' : 'unknown');
$uptimeSeconds = isset($olt['UPTIME_TICKS']) ? (int) floor((int) $olt['UPTIME_TICKS'] / 100) : 0;
?>
<body onload="getOltPage(<?php echo $idArgument; ?>, 'info')">
<?php require_once __DIR__ . '/navigation.php'; ?>
<main class="rp-shell-content">
    <header class="rp-page-header">
        <div>
            <h1><?php echo raisepon_escape($olt['OLT_NAME']); ?></h1>
            <p class="rp-page-subtitle"><?php echo raisepon_escape($olt['MODEL_NAME'] . ' / ' . $olt['IP_ADDRESS']); ?></p>
        </div>
        <span class="rp-badge rp-badge-<?php echo raisepon_escape($statusClass); ?>"><?php echo ucfirst(raisepon_escape($cachedStatus)); ?></span>
    </header>
    <section class="rp-metric-grid" aria-label="OLT summary">
        <div class="rp-metric"><span class="rp-metric-label">Temperature</span><strong class="rp-metric-value"><?php echo is_numeric($olt['TEMPERATURE']) ? raisepon_escape(number_format((float) $olt['TEMPERATURE'], 1) . ' C') : 'Unavailable'; ?></strong></div>
        <div class="rp-metric"><span class="rp-metric-label">CPU load</span><strong class="rp-metric-value"><?php echo is_numeric($olt['CPU_LOAD']) ? raisepon_escape(number_format((float) $olt['CPU_LOAD'], 1) . '%') : 'Unavailable'; ?></strong></div>
        <div class="rp-metric"><span class="rp-metric-label">Uptime</span><strong class="rp-metric-value"><?php echo $uptimeSeconds > 0 ? raisepon_escape(floor($uptimeSeconds / 86400) . 'd ' . floor(($uptimeSeconds % 86400) / 3600) . 'h') : 'Unavailable'; ?></strong></div>
        <div class="rp-metric"><span class="rp-metric-label">Last poll</span><strong class="rp-metric-value rp-updated-at"><?php echo raisepon_escape($olt['POLLED_AT'] ?: 'Not polled'); ?></strong></div>
    </section>
    <nav id="navbar2" class="rp-detail-tabs" aria-label="OLT details">
        <ul class="nav nav-tabs">
            <li class="active"><a href="#info" onclick="getOltPage(<?php echo $idArgument; ?>, 'info'); return false;">Info</a></li>
            <li><a href="#ports" onclick="getOltPage(<?php echo $idArgument; ?>, 'ports'); return false;">Ports</a></li>
            <li><a href="#graphs" onclick="getOltPage(<?php echo $idArgument; ?>, 'graphs'); return false;">Graphs</a></li>
        </ul>
    </nav>
    <div id="output" class="rp-detail-content" aria-live="polite"></div>
</main>
</body>
</html>
