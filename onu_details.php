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
        'SELECT CUSTOMERS.NAME, CUSTOMERS.SN,
            CUSTOMERS.PON_ONU_ID, OLT.NAME AS OLT_NAME,
            OLT_STATUS_CACHE.STATUS AS CACHED_OLT_STATUS,
            PON.PORT_ID, PON.SLOT_ID,
            CARDS_MODEL.PON_TYPE,
            ONU_STATUS_CACHE.STATUS AS CACHED_STATUS,
            ONU_STATUS_CACHE.OFFLINE_REASON AS CACHED_OFFLINE_REASON,
            ONU_STATUS_CACHE.POLLED_AT AS STATUS_POLLED_AT,
            ONU_RX_POWER.RX_POWER AS CACHED_RX_POWER, ONU_DIST.DIST AS CACHED_DISTANCE
         FROM CUSTOMERS
         LEFT JOIN OLT ON CUSTOMERS.OLT = OLT.ID
         LEFT JOIN OLT_STATUS_CACHE ON OLT.ID = OLT_STATUS_CACHE.OLT_ID
         LEFT JOIN PON ON CUSTOMERS.PON_PORT = PON.ID
         LEFT JOIN CARDS_MODEL ON PON.CARDS_MODEL_ID = CARDS_MODEL.ID
         LEFT JOIN ONU_STATUS_CACHE ON CUSTOMERS.ID = ONU_STATUS_CACHE.CUSTOMERS_ID
         LEFT JOIN (
             SELECT p.CUSTOMERS_ID, p.RX_POWER
             FROM ONU_RX_POWER AS p
             INNER JOIN (SELECT CUSTOMERS_ID, MAX(ID) AS ID FROM ONU_RX_POWER GROUP BY CUSTOMERS_ID) AS latest ON latest.ID = p.ID
         ) AS ONU_RX_POWER ON CUSTOMERS.ID = ONU_RX_POWER.CUSTOMERS_ID
         LEFT JOIN ONU_DIST ON CUSTOMERS.ID = ONU_DIST.CUSTOMERS_ID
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
<?php
$cachedStatus = isset($onu['CACHED_STATUS']) ? $onu['CACHED_STATUS'] : 'unknown';
$statusClass = $cachedStatus === '1' ? 'online' : ($cachedStatus === '2' ? 'pending' : ($cachedStatus === '3' ? 'offline' : 'unknown'));
$statusLabel = $cachedStatus === '1' ? 'Online' : ($cachedStatus === '2' ? 'Pending' : ($cachedStatus === '3' ? 'Offline' : 'Unknown'));
$power = $cachedStatus === '1' && isset($onu['CACHED_RX_POWER']) && is_numeric($onu['CACHED_RX_POWER']) ? (float) $onu['CACHED_RX_POWER'] : null;
$powerClass = $power === null ? 'rp-power-muted' : ($power < -25 ? 'rp-power-critical' : 'rp-power-good');
$polledAt = isset($onu['STATUS_POLLED_AT']) ? $onu['STATUS_POLLED_AT'] : null;
$offlineReason = isset($onu['CACHED_OFFLINE_REASON']) ? onu_offline_reason_label(
    isset($onu['PON_TYPE']) ? $onu['PON_TYPE'] : '',
    $onu['CACHED_OFFLINE_REASON']
) : '';
$oltIsOffline = isset($onu['CACHED_OLT_STATUS']) && $onu['CACHED_OLT_STATUS'] === 'offline';
?>
<body onload="getPage(<?php echo $idArgument; ?>, 'info')">
<?php require_once __DIR__ . '/navigation.php'; ?>
<main class="rp-shell-content">
    <header class="rp-page-header">
        <div>
            <h1><?php echo raisepon_escape($onu['NAME']); ?></h1>
            <p class="rp-page-subtitle"><?php echo raisepon_escape($onu['OLT_NAME']); ?> / <?php echo raisepon_escape($onu['SLOT_ID'] . '/' . $onu['PORT_ID'] . '/' . $onu['PON_ONU_ID']); ?> / <?php echo raisepon_escape($onu['SN']); ?></p>
        </div>
        <div class="rp-page-actions">
            <span class="rp-badge rp-badge-<?php echo raisepon_escape($statusClass); ?>">Cached: <?php echo $statusLabel; ?></span>
            <button type="button" class="btn btn-default" id="check-live-status" data-customer-id="<?php echo raisepon_escape($customer_id); ?>"<?php echo $oltIsOffline ? ' disabled title="The OLT is offline"' : ''; ?>>Check live status</button>
            <div role="status" aria-live="polite">
                <span id="live-status" class="rp-badge rp-badge-<?php echo $oltIsOffline ? 'offline' : 'unknown'; ?>">Live: <?php echo $oltIsOffline ? 'OLT offline' : 'Not checked'; ?></span>
                <span id="live-status-detail" class="rp-updated-at"><?php echo $oltIsOffline ? 'Refresh the OLT status after connectivity is restored.' : ''; ?></span>
            </div>
        </div>
    </header>
    <section class="rp-metric-grid" aria-label="ONU summary">
        <div class="rp-metric"><span class="rp-metric-label">Receive power</span><strong class="rp-metric-value <?php echo $powerClass; ?>"><?php echo $power !== null ? raisepon_escape(number_format($power, 2) . ' dBm') : 'Unavailable'; ?></strong></div>
        <div class="rp-metric"><span class="rp-metric-label">Distance</span><strong class="rp-metric-value"><?php echo is_numeric($onu['CACHED_DISTANCE']) ? raisepon_escape(number_format((float) $onu['CACHED_DISTANCE']) . ' m') : 'Unavailable'; ?></strong></div>
        <div class="rp-metric"><span class="rp-metric-label">Offline reason</span><strong class="rp-metric-value"><?php echo raisepon_escape($offlineReason !== '' ? $offlineReason : 'None'); ?></strong></div>
        <div class="rp-metric"><span class="rp-metric-label">Last poll</span><strong class="rp-metric-value rp-updated-at"><?php echo raisepon_escape($polledAt ?: 'Not polled'); ?></strong></div>
    </section>
    <nav id="navbar2" class="rp-detail-tabs" aria-label="ONU details">
        <ul class="nav nav-tabs">
            <li class="active"><a href="#info" onclick="getPage(<?php echo $idArgument; ?>, 'info'); return false;">Info</a></li>
            <li><a href="#ports" onclick="getPage(<?php echo $idArgument; ?>, 'ports'); return false;">Ports</a></li>
            <li><a href="#graphs" onclick="getPage(<?php echo $idArgument; ?>, 'graphs'); return false;">Graphs</a></li>
            <li><a href="#history" onclick="getPage(<?php echo $idArgument; ?>, 'history'); return false;">History</a></li>
        </ul>
    </nav>
    <div id="output" class="rp-detail-content" aria-live="polite"></div>
</main>
</body>
</html>
