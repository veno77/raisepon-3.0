<?php
require_once __DIR__ . '/common.php';
if ((int) $user_class < 6) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/dbconnect.php';
require_once __DIR__ . '/classes/snmp_class.php';
require_once __DIR__ . '/classes/onu_inventory.php';

$selected = isset($_POST['olt_id']) ? $_POST['olt_id'] : (isset($_GET['olt_id']) ? $_GET['olt_id'] : '');
$oltId = filter_var($selected, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
$error = '';
try {
    $olts = $db->query('SELECT ID, NAME, INET_NTOA(IP_ADDRESS) AS IP_ADDRESS, RO FROM OLT ORDER BY NAME')->fetchAll(PDO::FETCH_ASSOC);
    $selectedOlt = null;
    foreach ($olts as $olt) {
        if ($oltId !== false && (int) $olt['ID'] === $oltId) {
            $selectedOlt = $olt;
            break;
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$selectedOlt) {
            http_response_code(400);
            $error = 'Select a valid OLT.';
        } else {
            session_write_close();
            $lockName = 'raisepon_inventory_' . $oltId;
            $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
            $lock->execute(array($lockName));
            if ((int) $lock->fetchColumn() !== 1) {
                $error = 'An inventory scan is already running or the scan lock is unavailable.';
            } else {
                try {
                    $attempt = $db->prepare("INSERT INTO OLT_ONU_INVENTORY (OLT_ID, SNAPSHOT, ATTEMPTED_AT, LAST_ERROR) VALUES (?, '{}', NOW(), 'Scan interrupted or in progress') ON DUPLICATE KEY UPDATE ATTEMPTED_AT = NOW(), LAST_ERROR = 'Scan interrupted or in progress'");
                    $attempt->execute(array($oltId));
                    try {
                        $stmt = $db->prepare('SELECT DISTINCT CARDS_MODEL.PON_TYPE FROM PON LEFT JOIN CARDS_MODEL ON PON.CARDS_MODEL_ID = CARDS_MODEL.ID WHERE PON.OLT = ?');
                        $stmt->execute(array($oltId));
                        $types = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        set_time_limit(300);
                        $snapshot = inventory_scan_olt($selectedOlt['IP_ADDRESS'], $selectedOlt['RO'], $types);
                        $json = json_encode($snapshot);
                        if ($json === false) {
                            throw new RuntimeException('Unable to encode ONU inventory.');
                        }
                        $save = $db->prepare('UPDATE OLT_ONU_INVENTORY SET SNAPSHOT = ?, SCANNED_AT = NOW(), LAST_ERROR = NULL WHERE OLT_ID = ?');
                        $save->execute(array($json, $oltId));
                    } catch (RuntimeException $e) {
                        error_log('ONU inventory scan failed for OLT ' . $oltId . ': ' . $e->getMessage());
                        $failed = $db->prepare('UPDATE OLT_ONU_INVENTORY SET LAST_ERROR = ? WHERE OLT_ID = ?');
                        $failed->execute(array($e->getMessage(), $oltId));
                    } catch (SNMPException $e) {
                        error_log('ONU inventory SNMP scan failed for OLT ' . $oltId . '.');
                        $failed = $db->prepare("UPDATE OLT_ONU_INVENTORY SET LAST_ERROR = 'SNMP inventory scan failed.' WHERE OLT_ID = ?");
                        $failed->execute(array($oltId));
                    }
                } finally {
                    $release = $db->prepare('SELECT RELEASE_LOCK(?)');
                    $release->execute(array($lockName));
                }
                header('Location: onu_inventory.php?olt_id=' . rawurlencode((string) $oltId));
                exit;
            }
        }
    }

    $cache = null;
    $report = array();
    if ($selectedOlt) {
        $stmt = $db->prepare('SELECT SNAPSHOT, SCANNED_AT, ATTEMPTED_AT, LAST_ERROR FROM OLT_ONU_INVENTORY WHERE OLT_ID = ?');
        $stmt->execute(array($oltId));
        $cache = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($cache && $cache['SCANNED_AT']) {
            try {
                $snapshot = inventory_decode_snapshot($cache['SNAPSHOT']);
            } catch (RuntimeException $e) {
                error_log('ONU inventory error for OLT ' . $oltId . ': ' . $e->getMessage());
                $cache['LAST_ERROR'] = $cache['LAST_ERROR'] ?: 'Invalid saved ONU inventory. Run a new scan.';
                $snapshot = null;
            }
            if (!is_array($snapshot)) {
                $cache['SCANNED_AT'] = null;
            }
        }
        if ($cache && $cache['SCANNED_AT']) {
            $customers = $db->query('SELECT CUSTOMERS.ID, CUSTOMERS.NAME, CUSTOMERS.SN, CUSTOMERS.OLT AS OLT_ID, CUSTOMERS.PON_ONU_ID, PON.SLOT_ID, PON.PORT_ID, CARDS_MODEL.PON_TYPE FROM CUSTOMERS LEFT JOIN PON ON CUSTOMERS.PON_PORT = PON.ID AND PON.OLT = CUSTOMERS.OLT LEFT JOIN CARDS_MODEL ON PON.CARDS_MODEL_ID = CARDS_MODEL.ID')->fetchAll(PDO::FETCH_ASSOC);
            $indexes = inventory_customer_indexes($customers);
            $customersById = array();
            foreach ($customers as $customer) {
                $customersById[$customer['ID']] = $customer;
            }
            $counts = array();
            foreach ($snapshot as $type => $entries) {
                foreach ($entries as $identity) {
                    $identityKey = ($type === 'EPON' ? 'EPON:' : 'GPON:') . $identity;
                    $counts[$identityKey] = isset($counts[$identityKey]) ? $counts[$identityKey] + 1 : 1;
                }
            }
            foreach ($snapshot as $type => $entries) {
                foreach ($entries as $index => $identity) {
                    list($slot, $port, $onu) = id2type((int) $index);
                    $identityKey = ($type === 'EPON' ? 'EPON:' : 'GPON:') . $identity;
                    $classification = inventory_classify($type, $identity, $oltId, $slot, $port, $onu, $indexes, $counts[$identityKey] > 1);
                    if ($classification !== 'OK') {
                        $related = inventory_related_customers($type, $identity, $oltId, $slot, $port, $onu, $indexes);
                        $report[] = array($type, $slot, $port, $onu, $identity, $classification, $related);
                    }
                }
            }
        }
    }
} catch (PDOException $e) {
    error_log('ONU inventory database error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load ONU inventory. Check the database migrations and server logs.');
} catch (RuntimeException $e) {
    error_log('ONU inventory error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load ONU inventory. Check the server logs.');
}

require_once __DIR__ . '/header.php';
require_once __DIR__ . '/navigation.php';
?>
<main class="rp-shell-content">
    <header class="rp-page-header"><div>
        <h1>OLT ONU inventory</h1>
        <p class="rp-page-subtitle">Read-only comparison of the last OLT scan with current customer records.</p>
    </div></header>
    <?php if ($error !== '') { ?><div class="alert alert-warning"><?php echo raisepon_escape($error); ?></div><?php } ?>
    <section class="rp-toolbar rp-workbench-toolbar" aria-label="Inventory controls">
        <form method="get" class="rp-toolbar-form">
            <div class="form-group">
                <label for="inventory-olt">OLT</label>
                <select class="form-control" id="inventory-olt" name="olt_id">
                    <option value="">Select OLT</option>
                    <?php foreach ($olts as $olt) { ?>
                    <option value="<?php echo raisepon_escape($olt['ID']); ?>"<?php echo $selectedOlt && $olt['ID'] == $oltId ? ' selected' : ''; ?>><?php echo raisepon_escape($olt['NAME']); ?></option>
                    <?php } ?>
                </select>
            </div>
            <button class="btn btn-default" type="submit">Show inventory</button>
        </form>
        <?php if ($selectedOlt) { ?>
        <div class="rp-toolbar-utility">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?php echo raisepon_escape(csrf_token()); ?>">
                <input type="hidden" name="olt_id" value="<?php echo raisepon_escape($oltId); ?>">
                <button class="btn btn-primary" type="submit">Scan OLT</button>
            </form>
        </div>
        <?php } ?>
    </section>
    <?php if ($selectedOlt) { ?>
    <p>Scans use the PON types configured for this OLT. The existing automatic import may change the database independently.</p>
    <?php if (!$cache || !$cache['SCANNED_AT']) { ?>
        <div class="alert alert-warning">No successful inventory scan yet.</div>
    <?php } else { ?>
        <p>Last successful scan: <?php echo raisepon_escape($cache['SCANNED_AT']); ?><?php if (!empty($cache['LAST_ERROR']) || strtotime($cache['SCANNED_AT']) < time() - 86400) { ?> <strong>(stale)</strong><?php } ?>. PON types scanned: <?php echo raisepon_escape(implode(', ', array_keys($snapshot))); ?>.</p>
    <?php } ?>
    <?php if ($cache && !empty($cache['LAST_ERROR'])) { ?><div class="alert alert-warning">Last scan attempt (<?php echo raisepon_escape($cache['ATTEMPTED_AT']); ?>): <?php echo raisepon_escape($cache['LAST_ERROR']); ?></div><?php } ?>
    <?php if ($cache && $cache['SCANNED_AT']) { ?>
    <div class="rp-table-wrap"><table class="table table-hover rp-onu-table">
        <thead><tr><th>PON type</th><th>Slot</th><th>Port</th><th>ONU ID</th><th>OLT serial / MAC</th><th>Result</th><th>Related customers</th></tr></thead>
        <tbody>
        <?php foreach ($report as $entry) { ?><tr>
            <td data-label="PON type"><?php echo raisepon_escape($entry[0]); ?></td>
            <td data-label="Slot"><?php echo raisepon_escape($entry[1]); ?></td>
            <td data-label="Port"><?php echo raisepon_escape($entry[2]); ?></td>
            <td data-label="ONU ID"><?php echo raisepon_escape($entry[3]); ?></td>
            <td data-label="OLT serial / MAC"><?php echo raisepon_escape($entry[4]); ?></td>
            <td data-label="Result"><?php echo raisepon_escape($entry[5]); ?></td>
            <td data-label="Related customers"><?php if (!$entry[6]) { echo '-'; } foreach ($entry[6] as $customerId) {
                $customer = $customersById[$customerId]; ?>
                <div><?php echo raisepon_escape($customer['NAME'] . ' (' . $customer['SN'] . ', ID ' . $customerId . ')'); ?></div>
            <?php } ?></td>
        </tr><?php } ?>
        <?php if (!$report) { ?><tr><td colspan="7">No discrepancies in the last successful scan.</td></tr><?php } ?>
        </tbody>
    </table></div>
    <?php } ?>
    <?php } ?>
</main>
