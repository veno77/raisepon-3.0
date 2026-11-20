<?php
require_once dirname(__DIR__, 2) . '/config.php';

date_default_timezone_set('Europe/Sofia');
$raiseponConfig = raisepon_config();
$key = $raiseponConfig['jwt_secret'];
$iss = $raiseponConfig['jwt_issuer'];
$aud = $raiseponConfig['jwt_audience'];
$iat = time();
$nbf = $iat;
$exp = $iat + 3600;
?>