<?php
require_once __DIR__ . '/classes/onu_inventory.php';
$workbenchSubmit = $index_obj->getSubmit();
if ($workbenchSubmit === 'CONFIRM_DELETE') {
    if ((int) $user_class < 9 || !csrf_is_valid(isset($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        http_response_code(403);
        exit('Forbidden');
    }
    $customerIds = isset($_POST['data']) && is_array($_POST['data']) ? $_POST['data'] : array();
    foreach ($customerIds as $customerId) {
        if (!is_scalar($customerId) || !ctype_digit((string) $customerId)) {
            continue;
        }
        $customer = new customers();
        $customer->setCustomer_id((string) $customerId);
        $customer->get_data_customer();
        $customer->delete_customer();
    }
    $index_obj->setOlt_id(isset($_POST['olt_id']) ? $_POST['olt_id'] : null);
    $index_obj->setPon_id(isset($_POST['pon_id']) ? $_POST['pon_id'] : null);
    $index_obj->setOnline('YES');
    $index_obj->setOffline('YES');
    $index_obj->setPending('YES');
    $index_obj->setSubmit('LOAD');
    $workbenchSubmit = 'LOAD';
}

$rows = $index_obj->build_table();
if (!is_array($rows)) {
    $rows = array();
}
$visibleRows = array();
foreach ($rows as $customerRow) {
    $statusCode = isset($customerRow['CACHED_STATUS']) ? (string) $customerRow['CACHED_STATUS'] : 'unknown';
    if ($workbenchSubmit === 'LOAD') {
        if ($statusCode === '1' && $index_obj->getOnline() !== 'YES') continue;
        if ($statusCode === '2' && $index_obj->getPending() !== 'YES') continue;
        if ($statusCode === '3' && $index_obj->getOffline() !== 'YES') continue;
    }
    $visibleRows[] = $customerRow;
}
$oltIds = array();
foreach ($visibleRows as $customerRow) {
    if (!empty($customerRow['OLT_ID'])) {
        $oltIds[$customerRow['OLT_ID']] = $customerRow['OLT_ID'];
    }
}
$inventorySnapshots = $index_obj->getInventorySnapshots(array_values($oltIds));

$title = $workbenchSubmit === 'LOAD'
    ? trim($OLT_NAME . ' / ' . $PON_NAME . ' (' . $SLOT_ID . '/' . $PORT_ID . ')', ' /()')
    : ($workbenchSubmit === 'UNASSIGNED' ? 'Unassigned devices' : 'Search results');
$gponOfflineReasons = array(
    '1' => 'Unknown (1)',
    '3' => 'Host request (3)',
    '6' => 'Dying gasp received (6)',
    '7' => 'Emergency stop (7)',
    '10' => 'Ranging flag (10)',
    '11' => 'Duplicate ONU ID (11)',
    '12' => 'Backbone fiber cut (12)',
    '13' => 'Branch fiber cut (13)',
);
$offlineReasons = array(
    'GPON' => $gponOfflineReasons,
    'XGSPON' => $gponOfflineReasons,
    'EPON' => array(
        '1' => 'Unknown (1)',
        '2' => 'Dying gasp (2)',
        '3' => 'Backbone fiber cut (3)',
        '4' => 'Branch fiber cut (4)',
        '5' => 'OAM disconnect (5)',
        '6' => 'Duplicate registration (6)',
        '7' => 'OLT deregistration (7)',
    ),
);
?>
<?php if (!$isPartialRequest) { ?><div id="output"><?php } ?>
<main class="rp-shell-content rp-results">
    <header class="rp-page-header">
        <div>
            <h2><?php echo e($title); ?></h2>
            <p class="rp-page-subtitle"><?php echo count($visibleRows); ?> device<?php echo count($visibleRows) === 1 ? '' : 's'; ?></p>
        </div>
        <?php if ($workbenchSubmit === 'LOAD' && (int) $user_class >= 9) { ?>
        <div class="rp-page-actions">
            <button type="button" class="btn btn-danger" onclick="delete_selected(<?php echo js($index_obj->getOlt_id()); ?>, <?php echo js($index_obj->getPon_id()); ?>);">Delete selected</button>
        </div>
        <?php } ?>
    </header>
    <?php if (!empty($_SESSION['customer_edit_notice'])) { ?>
    <div class="alert alert-success" role="status"><?php echo e($_SESSION['customer_edit_notice']); ?></div>
    <?php unset($_SESSION['customer_edit_notice']); } ?>
    <?php if ($inventorySnapshots === null) { ?><div class="alert alert-warning">Unable to load ONU inventory. Check the database migrations and server logs.</div><?php } ?>

    <div class="rp-table-wrap">
        <table class="table table-hover rp-onu-table">
            <thead>
                <tr>
                    <?php if ((int) $user_class >= 9 && $workbenchSubmit === 'LOAD') { ?><th scope="col"><input type="checkbox" id="selectall" aria-label="Select all devices"></th><?php } ?>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="location">Location</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="name">Name</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="address">Address</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="service">Service</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="serial">Serial / MAC</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="power">Rx power</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="distance">Distance</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="status">Status</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="reason">Offline reason</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="sync">SYNC</button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="rp-sort-button" data-sort-key="polled">Last poll</button></th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($visibleRows as $customerRow) {
                    $statusCode = isset($customerRow['CACHED_STATUS']) ? (string) $customerRow['CACHED_STATUS'] : 'unknown';
                    $statusLabels = array('1' => array('Online', 'online'), '2' => array('Pending', 'pending'), '3' => array('Offline', 'offline'));
                    $status = isset($statusLabels[$statusCode]) ? $statusLabels[$statusCode] : array('Unknown', 'unknown');
                    $powerValue = $statusCode === '1' && isset($customerRow['CACHED_RX_POWER']) ? $customerRow['CACHED_RX_POWER'] : null;
                    $powerClass = !is_numeric($powerValue) ? 'rp-power-muted' : ((float) $powerValue < -25 ? 'rp-power-critical' : 'rp-power-good');
                    $powerText = is_numeric($powerValue) ? number_format((float) $powerValue, 2) . ' dBm' : 'Unavailable';
                    $distanceText = isset($customerRow['DIST']) && is_numeric($customerRow['DIST']) ? number_format((float) $customerRow['DIST']) . ' m' : 'Unavailable';
                    $polledAt = isset($customerRow['STATUS_POLLED_AT']) ? $customerRow['STATUS_POLLED_AT'] : null;
                    $isStale = !$polledAt || strtotime($polledAt) < time() - 1200;
                    $locationText = $customerRow['OLT_NAME'] . '/' . $customerRow['SLOT_ID'] . '/' . $customerRow['PORT_ID'] . '/' . $customerRow['PON_ONU_ID'];
                    $statusSortValue = array('1' => 1, '2' => 2, '3' => 3);
                    $statusSortValue = isset($statusSortValue[$statusCode]) ? $statusSortValue[$statusCode] : 9;
                    $reason = isset($customerRow['CACHED_OFFLINE_REASON']) ? (string) $customerRow['CACHED_OFFLINE_REASON'] : '';
                    $ponType = isset($customerRow['PON_TYPE']) ? $customerRow['PON_TYPE'] : '';
                    $reasonText = isset($offlineReasons[$ponType][$reason]) ? $offlineReasons[$ponType][$reason] : $reason;
                    $inventory = isset($customerRow['OLT_ID'], $inventorySnapshots[$customerRow['OLT_ID']]) ? $inventorySnapshots[$customerRow['OLT_ID']] : null;
                    list($syncText, $syncDetail) = inventory_sync_result($customerRow, $inventory);
                    $syncClass = $syncText === 'OK' ? 'online' : (in_array($syncText, array('Mismatch', 'Missing on OLT'), true) ? 'offline' : 'unknown');
                ?>
                <tr>
                    <?php if ((int) $user_class >= 9 && $workbenchSubmit === 'LOAD') { ?><td data-label="Select"><input type="checkbox" class="case" name="check_list[]" value="<?php echo e($customerRow['ID']); ?>" aria-label="Select <?php echo e($customerRow['NAME']); ?>"></td><?php } ?>
                    <td data-label="Location" data-sort-key="location" data-sort-value="<?php echo e($locationText); ?>"><?php echo e($locationText); ?></td>
                    <td data-label="Name" data-sort-key="name" data-sort-value="<?php echo e($customerRow['NAME']); ?>"><?php echo e($customerRow['NAME']); ?></td>
                    <td data-label="Address" data-sort-key="address" data-sort-value="<?php echo e($customerRow['ADDRESS']); ?>"><?php echo e($customerRow['ADDRESS']); ?></td>
                    <td data-label="Service" data-sort-key="service" data-sort-value="<?php echo e($customerRow['SERVICE_NAME']); ?>"><?php echo e($customerRow['SERVICE_NAME']); ?></td>
                    <td data-label="Serial / MAC" data-sort-key="serial" data-sort-value="<?php echo e($customerRow['SN']); ?>"><?php echo e($customerRow['SN']); ?></td>
                    <td data-label="Rx power" data-sort-key="power" data-sort-value="<?php echo is_numeric($powerValue) ? e($powerValue) : ''; ?>"><span class="<?php echo $powerClass; ?>"><?php echo e($powerText); ?></span></td>
                    <td data-label="Distance" data-sort-key="distance" data-sort-value="<?php echo is_numeric($customerRow['DIST']) ? e($customerRow['DIST']) : ''; ?>"><?php echo e($distanceText); ?></td>
                    <td data-label="Status" data-sort-key="status" data-sort-value="<?php echo $statusSortValue; ?>"><span class="rp-badge rp-badge-<?php echo $status[1]; ?>"><?php echo $status[0]; ?></span></td>
                    <td data-label="Offline reason" data-sort-key="reason" data-sort-value="<?php echo e($reasonText); ?>"><?php echo e($reasonText); ?></td>
                    <td data-label="SYNC" data-sort-key="sync" data-sort-value="<?php echo e($syncText); ?>"><span class="rp-badge rp-badge-<?php echo $syncClass; ?>"><?php echo e($syncText); ?></span><?php if ($syncDetail !== '') { ?><br><small><?php echo e($syncDetail); ?></small><?php } ?></td>
                    <td data-label="Last poll" class="rp-updated-at" data-sort-key="polled" data-sort-value="<?php echo e($polledAt); ?>">
                        <?php echo e($polledAt ?: 'Not polled'); ?>
                        <?php if ($isStale) { ?><span class="rp-badge rp-badge-warning">Stale</span><?php } ?>
                    </td>
                    <td data-label="Actions"><div class="rp-row-actions">
                        <?php if (!empty($customerRow['PON_ID'])) { ?><a class="btn btn-default btn-sm" href="onu_details.php?id=<?php echo rawurlencode((string) $customerRow['ID']); ?>">Details</a><?php } ?>
                        <?php if ((int) $user_class >= 6) {
                            if ($workbenchSubmit === 'SEARCH') { ?>
                                <button type="button" class="btn btn-default btn-sm" onclick="getCustomerSearch(<?php echo js($customerRow['ID']); ?>, 'SEARCH');">Edit</button>
                            <?php } else { ?>
                                <button type="button" class="btn btn-default btn-sm" onclick="getCustomer(<?php echo js($customerRow['ID']); ?>, 'YES', 'YES', 'YES', '<?php echo e($workbenchSubmit); ?>');">Edit</button>
                            <?php }
                        } ?>
                    </div></td>
                </tr>
                <?php } ?>
                <?php if (empty($visibleRows)) { ?><tr><td colspan="<?php echo (int) $user_class >= 9 && $workbenchSubmit === 'LOAD' ? 13 : 12; ?>" class="text-muted">No devices match these filters.</td></tr><?php } ?>
            </tbody>
        </table>
    </div>
</main>
<?php if (!$isPartialRequest) { ?></div><?php } ?>
<?php if (!$isPartialRequest) { ?>
<div class="modal fade" id="myModal" role="dialog" aria-labelledby="onu-modal-title" aria-modal="true">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button><h2 class="modal-title" id="onu-modal-title">ONU</h2></div>
        <div class="modal-body" id="modalbody"></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>
    </div></div>
</div>
<?php } ?>
