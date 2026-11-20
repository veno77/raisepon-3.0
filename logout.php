<?php

include ("common.php");

// Begin the session

// Unset all of the session variables.
session_unset();

$cookieParams = session_get_cookie_params();
setcookie(session_name(), '', array(
	'expires' => time() - 42000,
	'path' => $cookieParams['path'],
	'domain' => $cookieParams['domain'],
	'secure' => $cookieParams['secure'],
	'httponly' => $cookieParams['httponly'],
	'samesite' => isset($cookieParams['samesite']) ? $cookieParams['samesite'] : 'Lax',
));

// Destroy the session.
session_destroy();

header("Location: login.php");
exit;

?>

