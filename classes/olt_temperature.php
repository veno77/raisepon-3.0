<?php

function xgspon_temperature_sensors(array $descriptions, $descriptionOid) {
    $prefix = ltrim($descriptionOid, '.') . '.';
    $sensors = array();
    foreach ($descriptions as $oid => $description) {
        $oid = ltrim((string) $oid, '.');
        if (strpos($oid, $prefix) !== 0 || !is_string($description)) {
            continue;
        }
        $index = substr($oid, strlen($prefix));
        if (!preg_match('/^\d+(?:\.\d+)*$/D', $index)) {
            continue;
        }
        $description = trim($description);
        $sensors[$index] = $description === '' ? 'Sensor ' . $index : $description;
    }
    ksort($sensors, SORT_NATURAL);
    return $sensors;
}

function xgspon_environment_indices(array $sensors) {
    return array_keys(array_filter($sensors, function ($description) {
        return strcasecmp($description, 'Environment') === 0;
    }));
}

function xgspon_temperature_rrd_name($ip, $index) {
    return $ip . '_temp_' . $index . '.rrd';
}
