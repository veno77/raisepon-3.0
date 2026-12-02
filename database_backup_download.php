<?php
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/classes/backup_class.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	header('Allow: POST');
	exit('Method not allowed.');
}
if ((int) $user_class < 9) {
	http_response_code(403);
	exit('Administrator access is required.');
}

$dumpFile = null;
try {
	$backup = new backup();
	$dumpFile = $backup->create_database_dump();
	$config = raisepon_config();
	$downloadName = preg_replace('/[^A-Za-z0-9_.-]+/', '-', $config['db_name'])
		. '-' . gmdate('Ymd-His') . '.sql';
	$stream = fopen($dumpFile, 'rb');
	if ($stream === false) {
		throw new RuntimeException('Unable to open the database dump for download.');
	}

	register_shutdown_function(function () use ($dumpFile) {
		@unlink($dumpFile);
	});
	header('Content-Type: application/sql; charset=utf-8');
	header('Content-Disposition: attachment; filename="' . $downloadName . '"');
	header('Content-Length: ' . filesize($dumpFile));
	header('Cache-Control: private, no-store, no-cache, must-revalidate');
	header('Pragma: no-cache');
	header('X-Content-Type-Options: nosniff');
	fpassthru($stream);
	fclose($stream);
	@unlink($dumpFile);
	exit;
} catch (Throwable $e) {
	if ($dumpFile !== null) {
		@unlink($dumpFile);
	}
	error_log('Database backup download failed: ' . $e->getMessage());
	http_response_code(500);
	exit('Unable to create the database backup. Check the server logs and mysqldump configuration.');
}
