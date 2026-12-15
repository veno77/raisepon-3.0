<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
	ini_set('session.use_strict_mode', '1');
	ini_set('session.use_only_cookies', '1');
	$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower($_SERVER['HTTPS']) !== 'off';
	session_set_cookie_params(array(
		'lifetime' => 0,
		'path' => '/',
		'domain' => '',
		'secure' => $isHttps,
		'httponly' => true,
		'samesite' => 'Lax',
	));
	session_start();
}

$scriptName = isset($_SERVER['SCRIPT_NAME']) ? basename($_SERVER['SCRIPT_NAME']) : '';
$publicScripts = array('login.php', 'login_submit.php', 'logout.php');
$isCli = PHP_SAPI === 'cli';
if (!$isCli && !in_array($scriptName, $publicScripts, true) && empty($_SESSION['id'])) {
	$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
		&& strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
	if ($isAjax) {
		http_response_code(401);
		exit('Unauthorized');
	}
	header('Location: login.php');
	exit;
}

$user_class = isset($_SESSION["type"]) ? (int) $_SESSION["type"] : 0;
$cur_user_id = isset($_SESSION["id"]) ? $_SESSION["id"] : null;

if (!$isCli && !empty($_SESSION['id'])) {
	$now = time();
	if (!isset($_SESSION['last_activity'])) {
		$_SESSION['last_activity'] = $now;
	}
	if (!isset($_SESSION['session_started'])) {
		$_SESSION['session_started'] = $now;
	}
	$lastActivity = (int) $_SESSION['last_activity'];
	$sessionStarted = (int) $_SESSION['session_started'];
	$idleTimeout = 30 * 60;
	$absoluteTimeout = 12 * 60 * 60;

	if ($now - $lastActivity > $idleTimeout || $now - $sessionStarted > $absoluteTimeout) {
		session_unset();
		session_destroy();
		header('Location: login.php?expired=1');
		exit;
	}
	$_SESSION['last_activity'] = $now;
}

$pon_dropdown = array();

function csrf_token() {
	if (empty($_SESSION['csrf_token'])) {
		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
	}
	return $_SESSION['csrf_token'];
}

function csrf_is_valid($token) {
	return isset($_SESSION['csrf_token'])
		&& is_string($token)
		&& hash_equals($_SESSION['csrf_token'], $token);
}

if (!$isCli && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
	$csrfInput = isset($_POST['csrf_token']) ? $_POST['csrf_token']
		: (isset($_POST['form_token']) ? $_POST['form_token']
		: (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : null));
	if (!csrf_is_valid($csrfInput)) {
		http_response_code(403);
		exit('Invalid form submission. Refresh the page and try again.');
	}
}

function raisepon_escape($value) {
	return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

ini_set('display_errors','off');  

$snmpbulkwalk = "/usr/local/bin/snmpbulkwalk";
if(!is_file($snmpbulkwalk)) {
	$snmpbulkwalk = "/usr/bin/snmpbulkwalk";
}

$snmpbulkget = "/usr/local/bin/snmpbulkget";
if(!is_file($snmpbulkget)) {
	$snmpbulkget = "/usr/bin/snmpbulkget";
}

function test_input($data) {
	$data = trim($data);
	$data = stripslashes($data);
	$data = htmlspecialchars($data);
	return $data;
}

function onu_offline_reason_label($ponType, $reason) {
	$reason = (string) $reason;
	$gponReasons = array(
		'1' => 'Unknown (1)',
		'3' => 'Host request (3)',
		'6' => 'Dying gasp received (6)',
		'7' => 'Emergency stop (7)',
		'10' => 'Ranging flag (10)',
		'11' => 'Duplicate ONU ID (11)',
		'12' => 'Backbone fiber cut (12)',
		'13' => 'Branch fiber cut (13)',
	);
	$reasons = array(
		'GPON' => $gponReasons,
		'XGSPON' => $gponReasons,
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
	return isset($reasons[$ponType][$reason]) ? $reasons[$ponType][$reason] : $reason;
}

function type2id($slot, $pon_port, $onu_id) {
        $vif = "0001";
        $slot = str_pad(decbin($slot),5, "0", STR_PAD_LEFT);
        $pon_port = str_pad(decbin($pon_port), 6, "0", STR_PAD_LEFT);
        $onu_id = str_pad(decbin($onu_id), 16, "0", STR_PAD_LEFT);
        $big_onu_id = bindec($vif . $slot . "0" . $pon_port . $onu_id);
        return $big_onu_id;
}

function type2ponid ($slot, $pon_port) {
        $slot = decbin($slot);
        $pon_port = str_pad(decbin($pon_port), 6, "0", STR_PAD_LEFT);
        $pon_id = bindec($slot . $pon_port);
        return $pon_id;
}

function id2type($id) {
		$bin_id = decbin($id);
		$onu_id = bindec(substr($bin_id, -16));
		$pon_port = bindec(substr($bin_id, -22, 6));
		$slot = bindec(substr($bin_id, -28, 5));
		return array($slot, $pon_port, $onu_id);
}

?>
