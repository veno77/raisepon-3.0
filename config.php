<?php
/**
 * Application configuration is supplied by the process environment.
 * Do not put deployment secrets in this file or in version control.
 */
function raisepon_config()
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $required = array('RASEPON_DB_USER', 'RASEPON_DB_PASSWORD', 'RASEPON_JWT_SECRET');
    $values = array();
    foreach ($required as $name) {
        $value = getenv($name);
        if ($value === false || $value === '') {
            throw new RuntimeException('Required application environment variable is not configured: ' . $name);
        }
        $values[$name] = $value;
    }

    if (strlen($values['RASEPON_JWT_SECRET']) < 32) {
        throw new RuntimeException('RASEPON_JWT_SECRET must contain at least 32 characters.');
    }

    $config = array(
        'db_host' => getenv('RASEPON_DB_HOST') ?: 'localhost',
        'db_name' => getenv('RASEPON_DB_NAME') ?: 'raisepon',
        'db_user' => $values['RASEPON_DB_USER'],
        'db_password' => $values['RASEPON_DB_PASSWORD'],
        'jwt_secret' => $values['RASEPON_JWT_SECRET'],
        'jwt_issuer' => getenv('RASEPON_JWT_ISSUER') ?: 'Raisepon',
        'jwt_audience' => getenv('RASEPON_JWT_AUDIENCE') ?: 'Raisepon',
    );

    return $config;
}
?>
