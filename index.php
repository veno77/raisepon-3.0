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

if (in_array($index_obj->getSubmit(), array('LOAD', 'SEARCH', 'UNASSIGNED', 'CONFIRM_DELETE'), true)) {
    require __DIR__ . '/onu_workbench.php';
    exit;
}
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
                        print '<option value="' . e($oltRow['ID']) . '">' . e($oltRow['NAME']) . '</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label for="select-pon">PON port</label>
                <select class="form-control" id="select-pon" name="pon_id">
                    <option value="">Select PON port</option>
                </select>
            </div>
            <fieldset class="rp-status-filters">
                <legend>Status</legend>
                <label><input type="checkbox" id="online" name="online" value="YES" checked> Online</label>
                <label><input type="checkbox" id="offline" name="offline" value="YES" checked> Offline</label>
                <label><input type="checkbox" id="pending" name="pending" value="YES" checked> Pending</label>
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
                <input id="search-name" type="search" name="name" class="form-control" placeholder="Subscriber name">
            </div>
            <div class="form-group rp-toolbar-search">
                <label for="search-address">Address</label>
                <input id="search-address" type="search" name="address" class="form-control" placeholder="Street or address">
            </div>
            <div class="form-group">
                <label for="search-egn">EGN</label>
                <input id="search-egn" type="search" name="egn" maxlength="10" class="form-control" placeholder="EGN">
            </div>
            <div class="form-group rp-toolbar-search">
                <label for="search-sn">Serial or MAC</label>
                <input id="search-sn" type="search" name="sn" maxlength="17" class="form-control" placeholder="Serial number / MAC">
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
<section id="output" class="rp-results" aria-live="polite"></section>
<div class="modal fade" id="myModal" role="dialog" aria-labelledby="onu-modal-title" aria-modal="true">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button><h2 class="modal-title" id="onu-modal-title">ONU</h2></div>
        <div class="modal-body" id="modalbody"></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>
    </div></div>
</div>
<?php } ?>
