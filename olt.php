<?php
require_once __DIR__ . '/common.php';
if ((int) $user_class < 6) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/navigation.php';
require_once __DIR__ . '/classes/olt_class.php';

function olt_page_escape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$olt_obj = new olt();
$notice = null;
$noticeType = 'success';
$writeActions = array('ADD', 'EDIT', 'DELETE', 'SAVE');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submit = $olt_obj->getSubmit();
    if (!in_array($submit, $writeActions, true)) {
        http_response_code(400);
        exit('Invalid OLT action.');
    }
    if ((int) $user_class < 9) {
        http_response_code(403);
        exit('Administrator access is required for OLT configuration.');
    }

    $validationError = null;
    if ($submit === 'ADD' || $submit === 'EDIT') {
        if ($olt_obj->getName() === null || trim($olt_obj->getName()) === '') {
            $validationError = 'OLT name is required.';
        } elseif (!ctype_digit((string) $olt_obj->getOlt_model()) || (int) $olt_obj->getOlt_model() < 1) {
            $validationError = 'A valid OLT model is required.';
        } elseif (filter_var($olt_obj->getOlt_ip_address(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            $validationError = 'A valid IPv4 address is required.';
        } elseif ($olt_obj->getSnmp_community_ro() === null || trim($olt_obj->getSnmp_community_ro()) === ''
            || $olt_obj->getSnmp_community_rw() === null || trim($olt_obj->getSnmp_community_rw()) === '') {
            $validationError = 'SNMP read-only and read-write communities are required.';
        } elseif ($submit === 'EDIT' && (!ctype_digit((string) $olt_obj->getOlt_id()) || (int) $olt_obj->getOlt_id() < 1)) {
            $validationError = 'A valid OLT ID is required.';
        } elseif ($olt_obj->getBackup_id() !== null && $olt_obj->getBackup_id() !== ''
            && (!ctype_digit((string) $olt_obj->getBackup_id()) || (int) $olt_obj->getBackup_id() < 1)) {
            $validationError = 'A valid backup server is required.';
        }
    } elseif (!ctype_digit((string) $olt_obj->getOlt_id()) || (int) $olt_obj->getOlt_id() < 1) {
        $validationError = 'A valid OLT ID is required.';
    }

    if ($validationError !== null) {
        $notice = $validationError;
        $noticeType = 'danger';
    } elseif ($submit === 'ADD') {
        $error = $olt_obj->create_olt();
        $notice = !empty($error) ? $error : 'OLT added.';
        $noticeType = !empty($error) ? 'danger' : 'success';
    } elseif ($submit === 'EDIT') {
        $error = $olt_obj->edit_olt();
        $notice = !empty($error) ? $error : 'OLT updated.';
        $noticeType = !empty($error) ? 'danger' : 'success';
    } elseif ($submit === 'DELETE') {
        $error = $olt_obj->delete_olt();
        $notice = !empty($error) ? $error : 'OLT deleted.';
        $noticeType = !empty($error) ? 'danger' : 'success';
    } elseif ($submit === 'SAVE') {
        try {
            $error = $olt_obj->save_olt();
        } catch (Throwable $e) {
            error_log('OLT configuration save failed: ' . $e->getMessage());
            $error = 'Unable to save OLT configuration.';
        }
        $notice = !empty($error) ? $error : 'OLT configuration save requested.';
        $noticeType = !empty($error) ? 'danger' : 'success';
    }
}

$rows = $olt_obj->build_table_olt();
if (!is_array($rows)) {
    $rows = array();
    $notice = 'Unable to load OLT data.';
    $noticeType = 'danger';
}
?>
<main class="rp-shell-content">
    <header class="rp-page-header">
        <div>
            <h1>OLT fleet</h1>
            <p class="rp-page-subtitle">Device health and configuration overview</p>
        </div>
        <?php if ((int) $user_class >= 9) { ?>
            <div class="rp-page-actions">
                <button type="button" class="btn btn-primary" onclick="getOlt();">Add OLT</button>
            </div>
        <?php } ?>
    </header>

    <?php if ($notice !== null) { ?>
    <div class="rp-alert rp-alert-<?php echo olt_page_escape($noticeType); ?>" role="status">
        <?php echo olt_page_escape($notice); ?>
    </div>
    <?php } ?>

    <div class="rp-table-wrap">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th scope="col">OLT</th>
                    <th scope="col">Model</th>
                    <th scope="col">IP address</th>
                    <th scope="col">Status</th>
                    <th scope="col">Temperature</th>
                    <th scope="col">CPU</th>
                    <th scope="col">Uptime</th>
                    <th scope="col">Last poll</th>
                    <th scope="col">Backup</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) {
                    $cachedStatus = isset($row['CACHED_STATUS']) ? $row['CACHED_STATUS'] : 'unknown';
                    $statusClass = $cachedStatus === 'online' ? 'online' : ($cachedStatus === 'offline' ? 'offline' : 'unknown');
                    $temperature = isset($row['CACHED_TEMPERATURE']) && is_numeric($row['CACHED_TEMPERATURE'])
                        ? number_format((float) $row['CACHED_TEMPERATURE'], 1) . '&deg;C'
                        : 'Unavailable';
                    $cpu = isset($row['CACHED_CPU_LOAD']) && is_numeric($row['CACHED_CPU_LOAD'])
                        ? number_format((float) $row['CACHED_CPU_LOAD'], 1) . '%'
                        : 'Unavailable';
                    $uptimeTicks = isset($row['CACHED_UPTIME_TICKS']) ? (int) $row['CACHED_UPTIME_TICKS'] : 0;
                    $uptimeSeconds = (int) floor($uptimeTicks / 100);
                    $uptime = $uptimeSeconds > 0
                        ? floor($uptimeSeconds / 86400) . 'd ' . floor(($uptimeSeconds % 86400) / 3600) . 'h'
                        : 'Unavailable';
                    $isOnline = $cachedStatus === 'online';
                ?>
                <tr>
                    <td><strong><?php echo olt_page_escape($row['NAME']); ?></strong></td>
                    <td><?php echo olt_page_escape($row['OLT_NAME']); ?></td>
                    <td><?php echo olt_page_escape($row['IP_ADDRESS']); ?></td>
                    <td><span class="rp-badge rp-badge-<?php echo olt_page_escape($statusClass); ?>"><?php echo ucfirst(olt_page_escape($cachedStatus)); ?></span></td>
                    <td><?php echo $temperature; ?></td>
                    <td><?php echo $cpu; ?></td>
                    <td><?php echo olt_page_escape($uptime); ?></td>
                    <td class="rp-updated-at"><?php echo olt_page_escape($row['STATUS_POLLED_AT'] ?: 'Not polled yet'); ?></td>
                    <td><?php echo olt_page_escape($row['BACKUP_NAME'] ?: 'Not configured'); ?></td>
                    <td>
                        <div class="rp-row-actions">
                            <a class="btn btn-default btn-sm" href="olt_details.php?id=<?php echo rawurlencode((string) $row['ID']); ?>">Details</a>
                            <?php if ((int) $user_class >= 9 && $isOnline) { ?>
                            <form action="olt.php" method="post" class="rp-inline-form">
                                <input type="hidden" name="olt_id" value="<?php echo olt_page_escape($row['ID']); ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo olt_page_escape(csrf_token()); ?>">
                                <button type="submit" class="btn btn-default btn-sm" name="SUBMIT" value="SAVE">Save config</button>
                            </form>
                            <?php } ?>
                            <?php if ((int) $user_class >= 9) { ?>
                                <button type="button" class="btn btn-default btn-sm" onclick="getOlt(<?php echo (int) $row['ID']; ?>);">Edit</button>
                            <?php } ?>
                        </div>
                    </td>
                </tr>
                <?php } ?>
                <?php if (empty($rows)) { ?>
                <tr><td colspan="10" class="text-muted">No OLTs configured.</td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</main>

<div class="modal fade" id="myModal" role="dialog" aria-labelledby="olt-modal-title" aria-modal="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                <h2 class="modal-title" id="olt-modal-title">OLT configuration</h2>
            </div>
            <div class="modal-body" id="modalbody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
