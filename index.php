<?php
require_once __DIR__ . '/common.php';
if ((int) $user_class < 6) {
    http_response_code(403);
    exit('Forbidden');
}

$isAjaxRequest = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
$isPartialRequest = $isAjaxRequest
    || (isset($_POST['SUBMIT']) && $_POST['SUBMIT'] === 'CONFIRM_DELETE');
if (!$isPartialRequest) {
    require_once __DIR__ . '/header.php';
    require_once __DIR__ . '/navigation.php';
}
require_once __DIR__ . '/classes/index_class.php';
require_once __DIR__ . '/classes/customers_class.php';

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function js($value) {
    return htmlspecialchars(json_encode((string) $value), ENT_QUOTES, 'UTF-8');
}

csrf_token();
if (!$isPartialRequest) {
    echo '<script>window.raiseponCsrfToken = ' . json_encode($_SESSION['csrf_token']) . ';</script>';
}

$index_obj = new index();
$oltName = '';
$ponName = '';
$slotId = '';
$portId = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($index_obj->getOlt_id())) {
        $oltName = $index_obj->getOlt_name();
    }
    if (!empty($index_obj->getPon_id())) {
        $ponData = $index_obj->getPon_data();
        if (is_array($ponData)) {
            $ponName = isset($ponData['NAME']) ? $ponData['NAME'] : '';
            $slotId = isset($ponData['SLOT_ID']) ? $ponData['SLOT_ID'] : '';
            $portId = isset($ponData['PORT_ID']) ? $ponData['PORT_ID'] : '';
        }
    }
}

$showResults = in_array($index_obj->getSubmit(), array('LOAD', 'SEARCH', 'UNASSIGNED', 'CONFIRM_DELETE'), true);
if ($isPartialRequest && $showResults) {
    require __DIR__ . '/onu_workbench.php';
    exit;
}
$loadResults = $index_obj->getSubmit() === 'LOAD';
$searchResults = $index_obj->getSubmit() === 'SEARCH';
?>
<?php if (!$isPartialRequest) { ?>
<main class="rp-shell-content">
    <header class="rp-page-header">
        <div>
            <h1>ONU Workbench</h1>
            <p class="rp-page-subtitle">Find subscribers, check device health, and manage provisioning.</p>
        </div>
    </header>
    <section class="rp-toolbar rp-workbench-toolbar" aria-label="ONU filters">
        <form id="load" method="post" class="rp-toolbar-form">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="SUBMIT" value="LOAD">
            <input type="hidden" name="initial" value="YES">
            <div class="form-group">
                <label for="select-olt">OLT</label>
                <select class="form-control" id="select-olt" name="olt_id">
                    <option value="">Select OLT</option>
                    <?php
                    $oltRows = $index_obj->get_from_olt();
                    if (!is_array($oltRows)) {
                        $oltRows = array();
                    }
                    foreach ($oltRows as $oltRow) {
                        $selected = $loadResults && (string) $oltRow['ID'] === (string) $index_obj->getOlt_id() ? ' selected' : '';
                        print '<option value="' . e($oltRow['ID']) . '"' . $selected . '>' . e($oltRow['NAME']) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="select-pon">PON port</label>
                <select class="form-control" id="select-pon" name="pon_id">
                    <option value="">Select PON port</option>
                    <?php
                    if ($loadResults && ctype_digit((string) $index_obj->getOlt_id())) {
                        $customer = new customers();
                        $customer->setOlt($index_obj->getOlt_id());
                        $ponRows = $customer->get_Pon_ports();
                        if (is_array($ponRows)) {
                            foreach ($ponRows as $ponRow) {
                                $selected = (string) $ponRow['ID'] === (string) $index_obj->getPon_id() ? ' selected' : '';
                                echo '<option value="' . e($ponRow['ID']) . '"' . $selected . '>' . e($ponRow['NAME'] . ' === ' . $ponRow['SLOT_ID'] . '/' . $ponRow['PORT_ID']) . '</option>';
                            }
                        } else {
                            error_log('Unable to load PON ports for workbench: ' . $ponRows);
                            echo '<option disabled>Unable to load PON ports</option>';
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="select-device-type">Device type</label>
                <select class="form-control" id="select-device-type" name="device_type">
                    <option value="">All device types</option>
                    <?php
                    if ($loadResults && ctype_digit((string) $index_obj->getOlt_id()) &&
                        ctype_digit((string) $index_obj->getPon_id())) {
                        $deviceTypes = $index_obj->get_device_types(
                            $index_obj->getOlt_id(),
                            $index_obj->getPon_id()
                        );
                        if (!$deviceTypes) {
                            echo '<option value="" disabled>No device types recorded</option>';
                        }
                        foreach ($deviceTypes as $deviceType) {
                            $selected = (string) $deviceType === (string) $index_obj->getDeviceType()
                                ? ' selected'
                                : '';
                            echo '<option value="' . e($deviceType) . '"' . $selected . '>' .
                                e($deviceType) . '</option>';
                        }
                    }
                    ?>
                </select>
            </div>
            <fieldset class="rp-status-filters">
                <legend>Status</legend>
                <label><input type="checkbox" id="online" name="online" value="YES"<?php if (!$loadResults || $index_obj->getOnline() === 'YES') echo ' checked'; ?>> Online</label>
                <label><input type="checkbox" id="offline" name="offline" value="YES"<?php if (!$loadResults || $index_obj->getOffline() === 'YES') echo ' checked'; ?>> Offline</label>
                <label><input type="checkbox" id="pending" name="pending" value="YES"<?php if (!$loadResults || $index_obj->getPending() === 'YES') echo ' checked'; ?>> Pending</label>
            </fieldset>
            <div class="rp-toolbar-actions">
                <button class="btn btn-primary" type="button" onclick="LoadIndex();">Load devices</button>
            </div>
        </form>
        <form id="search" method="post" class="rp-toolbar-form rp-search-form">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="SUBMIT" value="SEARCH">
            <input type="hidden" name="initial" value="YES">
            <div class="form-group rp-toolbar-search">
                <label for="search-name">Name</label>
                <input id="search-name" type="search" name="name" class="form-control" placeholder="Subscriber name" value="<?php echo $searchResults ? e($index_obj->getName()) : ''; ?>">
            </div>
            <div class="form-group rp-toolbar-search">
                <label for="search-address">Address</label>
                <input id="search-address" type="search" name="address" class="form-control" placeholder="Street or address" value="<?php echo $searchResults ? e($index_obj->getAddress()) : ''; ?>">
            </div>
            <div class="form-group">
                <label for="search-phone-number">Phone number</label>
                <input id="search-phone-number" type="search" name="phone_number" maxlength="32" class="form-control" placeholder="Phone number" value="<?php echo $searchResults ? e($index_obj->getPhoneNumber()) : ''; ?>">
            </div>
            <div class="form-group rp-toolbar-search">
                <label for="search-sn">Serial or MAC</label>
                <input id="search-sn" type="search" name="sn" maxlength="17" class="form-control" placeholder="Serial number / MAC" value="<?php echo $searchResults ? e($index_obj->getSn()) : ''; ?>">
            </div>
            <div class="rp-toolbar-actions">
                <button class="btn btn-primary" type="button" onclick="SearchIndex();">Search</button>
            </div>
        </form>
        <div class="rp-toolbar-utility">
            <form id="unassigned" method="post">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="SUBMIT" value="UNASSIGNED">
                <button class="btn btn-default" type="button" onclick="UnassignedIndex();">Unassigned devices</button>
            </form>
            <a class="btn btn-default" href="onu_inventory.php">OLT ONU inventory</a>
        </div>
    </section>
</main>
<section id="output" class="rp-results" aria-live="polite"<?php if ($showResults) echo ' data-server-results="true"'; ?>><?php
if ($showResults) {
    require __DIR__ . '/onu_workbench.php';
}
?></section>
<div class="modal fade" id="myModal" role="dialog" aria-labelledby="onu-modal-title" aria-modal="true">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button><h2 class="modal-title" id="onu-modal-title">ONU</h2></div>
        <div class="modal-body" id="modalbody"></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>
    </div></div>
</div>
<?php } ?>
