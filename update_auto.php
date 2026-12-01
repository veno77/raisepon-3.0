<?php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/classes/customers_class.php';

$failed = false;
$customer = new customers();
foreach ($customer->not_paid() as $error) {
	error_log('Automatic update: ' . $error);
	$failed = true;
}

$scanErrors = array();
$rows = $customer->get_Illegal_onus(false, $scanErrors);
if (!is_array($rows)) {
	error_log('Automatic update: illegal ONU scan failed: ' . $rows);
	exit(1);
}

// Illegal ONU discovery is not a complete provisioned inventory and must not
// replace OLT_ONU_INVENTORY.SNAPSHOT.
try {
	$conn = db_connect::getInstance();
	$errorStmt = $conn->db->prepare('UPDATE OLT_ONU_INVENTORY SET LAST_ERROR = ?, ATTEMPTED_AT = NOW() WHERE OLT_ID = ?');
	foreach ($scanErrors as $error) {
		if (preg_match('/^OLT (\d+):/', $error, $matches)) {
			$oltId = (int) $matches[1];
			$errorStmt->execute(array($error, $oltId));
		}
	}
} catch (PDOException $e) {
	error_log('Automatic update: unable to update scan cache: ' . $e->getMessage());
	$failed = true;
}

if ($scanErrors) {
	$failed = true;
}
$serialCounts = array();
foreach ($rows as $onus) {
	foreach ($onus as $onu) {
		$serialCounts[$onu[0]] = isset($serialCounts[$onu[0]]) ? $serialCounts[$onu[0]] + 1 : 1;
	}
}
foreach ($rows as $olt => $onus) {
	foreach ($onus as $onu) {
		if ($serialCounts[$onu[0]] > 1) {
			error_log('Automatic update: an illegal ONU appears in multiple locations; no changes made.');
			$failed = true;
			continue;
		}
		$customer = new customers();
		$pending = $customer->has_pending_not_paid($onu[0]);
		if ($pending !== false) {
			if (is_string($pending)) {
				error_log('Automatic update: ' . $pending);
				$failed = true;
			}
			continue;
		}
		$matches = $customer->check_Auto($onu[0]);
		if (!is_array($matches)) {
			error_log('Automatic update: customer lookup failed: ' . $matches);
			$failed = true;
			continue;
		}
		if (count($matches) > 1) {
			error_log('Automatic update: multiple customers match an illegal ONU on OLT ' . $olt . '; no changes made.');
			$failed = true;
			continue;
		}
		foreach ($matches as $match) {
			if ($match['AUTO'] !== 'YES') {
				continue;
			}
			$customer = new customers();
			$customer->setCustomer_id($match['ID']);
			$ports = $customer->get_Pon_port($olt, $onu[1], $onu[2]);
			if (!is_array($ports) || count($ports) !== 1) {
				error_log('Automatic update: customer ' . $match['ID'] . ': expected one PON mapping for OLT ' . $olt . ', slot ' . $onu[1] . ', port ' . $onu[2] . (is_string($ports) ? ': ' . $ports : '.'));
				$failed = true;
				continue;
			}
			if (!isset($ports[0]['PON_TYPE']) || $ports[0]['PON_TYPE'] !== $onu[4]) {
				error_log('Automatic update: customer ' . $match['ID'] . ': PON type does not match the illegal ONU.');
				$failed = true;
				continue;
			}
			$error = $customer->get_data_customer();
			if ($error || $customer->getAuto() !== 'YES' || !in_array($customer->getOld_state(), array('YES', 'NO'), true)
				|| inventory_identity($customer->getSn(), $onu[4]) !== $onu[0]) {
				error_log('Automatic update: customer ' . $match['ID'] . ': unable to load a valid AUTO customer' . ($error ? ': ' . $error : '.'));
				$failed = true;
				continue;
			}
			if ($customer->getOld_state() === 'NO' && $ports[0]['PON_TYPE'] === 'XGSPON') {
				error_log('Automatic update: customer ' . $match['ID'] . ': cannot safely provision a disabled XGSPON ONU.');
				$failed = true;
				continue;
			}
			$customer->setState($customer->getOld_state());
			$customer->setOlt($olt);
			$customer->setPon_port($ports[0]['ID']);
			$customer->require_olt_onu_id();
			if ((string) $customer->getOld_olt() === (string) $olt && (string) $customer->getOld_pon_port() === (string) $ports[0]['ID']) {
				$error = $customer->prepare_automatic_repair($onu[1], $onu[2]);
				if ($error) {
					error_log('Automatic update: customer ' . $match['ID'] . ': ' . $error);
					$failed = true;
					continue;
				}
			}
			try {
				$error = $customer->edit_customer();
			} catch (SNMPException $e) {
				$error = 'SNMP error: ' . $e->getMessage();
			}
			if ($error) {
				error_log('Automatic update: customer ' . $match['ID'] . ': ' . $error . ' Check the database and OLT before retrying; changes may be partial.');
				$failed = true;
			}
		}
	}
}
exit($failed ? 1 : 0);
