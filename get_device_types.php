<?php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/classes/index_class.php';

if ((int) $user_class < 6 || !isset($_GET['olt_id'], $_GET['pon_id']) ||
	!ctype_digit((string) $_GET['olt_id']) || !ctype_digit((string) $_GET['pon_id'])) {
	http_response_code(400);
	exit;
}

echo '<option value="">All device types</option>';
$deviceTypes = (new index())->get_device_types($_GET['olt_id'], $_GET['pon_id']);
foreach ($deviceTypes as $deviceType) {
	echo '<option value="' . htmlspecialchars((string) $deviceType, ENT_QUOTES, 'UTF-8') . '">' .
		htmlspecialchars((string) $deviceType, ENT_QUOTES, 'UTF-8') . '</option>';
}
