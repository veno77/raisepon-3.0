<?php

function inventory_identity($value, $ponType) {
    if (!is_string($value)) {
        return null;
    }
    $value = trim($value);
    if ($ponType === 'EPON') {
        $value = preg_replace('/[:\s-]/', '', $value);
        return preg_match('/^[0-9a-f]{12}$/i', $value) ? strtoupper($value) : null;
    }
    if ($ponType !== 'GPON' && $ponType !== 'XGSPON') {
        return null;
    }
    return $value !== '' && preg_match('/^[\x21-\x7e]+$/', $value) ? strtoupper($value) : null;
}

function inventory_snmp_identity($value, $ponType) {
    if (!is_string($value)) {
        throw new RuntimeException('Invalid serial response.');
    }
    if (preg_match('/^Hex-STRING:\s*([0-9a-f\s]+)$/i', trim($value), $match)) {
        $hex = preg_replace('/\s+/', '', $match[1]);
        if (strlen($hex) % 2 !== 0) {
            throw new RuntimeException('Invalid hexadecimal serial response.');
        }
        $decoded = hex2bin($hex);
        $identity = $ponType === 'EPON' ? $hex : $decoded;
    } elseif (preg_match('/^(?:STRING|OCTET STRING):\s*(.*)$/is', trim($value), $match)) {
        $identity = $match[1];
        if (strlen($identity) >= 2 && $identity[0] === '"' && substr($identity, -1) === '"') {
            $identity = substr($identity, 1, -1);
        }
        if ($ponType === 'EPON' && strlen($identity) === 6) {
            $identity = bin2hex($identity);
        }
    } else {
        throw new RuntimeException('Unrecognized serial response.');
    }
    $normalized = inventory_identity($identity, $ponType);
    if ($normalized === null) {
        throw new RuntimeException('Invalid ONU serial or MAC returned by OLT.');
    }
    return $normalized;
}

function inventory_decode_snapshot($json) {
    $snapshot = json_decode($json, true);
    if (!is_array($snapshot) || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Invalid saved ONU inventory.');
    }
    foreach ($snapshot as $type => $entries) {
        if (!in_array($type, array('GPON', 'EPON', 'XGSPON'), true) || !is_array($entries)) {
            throw new RuntimeException('Invalid saved ONU inventory.');
        }
        foreach ($entries as $index => $identity) {
            if (!ctype_digit((string) $index) || inventory_identity($identity, $type) !== $identity) {
                throw new RuntimeException('Invalid saved ONU inventory.');
            }
        }
    }
    return $snapshot;
}

function inventory_parse_walk($oid, $type, array $walk) {
    $entries = array();
    $prefix = ltrim($oid, '.') . '.';
    foreach ($walk as $key => $value) {
        $key = ltrim((string) $key, '.');
        if (strpos($key, $prefix) !== 0) {
            throw new RuntimeException('Unexpected OID in ONU inventory.');
        }
        $index = substr($key, strlen($prefix));
        if (!ctype_digit($index) || strlen($index) > 10 || (float) $index > 4294967295) {
            throw new RuntimeException('Invalid ONU index in inventory.');
        }
        $index = (int) $index;
        list($slot, $port, $onu) = id2type($index);
        if (type2id($slot, $port, $onu) !== $index || isset($entries[$index])) {
            throw new RuntimeException('Unexpected or duplicate ONU index in inventory.');
        }
        $entries[$index] = inventory_snmp_identity($value, $type);
    }
    return $entries;
}

function inventory_scan_olt($ip, $community, array $types) {
    if (!$ip || !is_string($community) || $community === '' || !$types) {
        throw new RuntimeException('OLT configuration or PON types are incomplete.');
    }
    if (!class_exists('SNMP')) {
        throw new RuntimeException('PHP SNMP extension is unavailable.');
    }
    $oids = new snmp_oid();
    $snapshot = array();
    foreach ($types as $type) {
        if (!in_array($type, array('GPON', 'EPON', 'XGSPON'), true)) {
            throw new RuntimeException('A configured PON has an unsupported or missing type.');
        }
        $oid = $oids->get_pon_oid('onu_sn_oid', $type);
        $session = new SNMP(SNMP::VERSION_2C, $ip, $community, 2000000, 2);
        try {
            $session->valueretrieval = SNMP_VALUE_LIBRARY;
            $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
            $session->quick_print = false;
            $walk = @$session->walk($oid);
            if (!is_array($walk) || $session->getErrno() !== 0) {
                throw new RuntimeException('SNMP inventory walk failed for ' . $type . '.');
            }
            if (!$walk) {
                throw new RuntimeException('The ' . $type . ' inventory walk returned no entries; an empty table cannot be confirmed.');
            }
            $snapshot[$type] = inventory_parse_walk($oid, $type, $walk);
        } finally {
            $session->close();
        }
    }
    return $snapshot;
}

function inventory_sync_result(array $row, $cache) {
    if (empty($row['OLT_ID']) || empty($row['PON_ID']) || !isset($row['SLOT_ID'], $row['PORT_ID'], $row['PON_ONU_ID'])) {
        return array('Not assigned', '');
    }
    if (!isset($row['PON_OLT_ID']) || (string) $row['PON_OLT_ID'] !== (string) $row['OLT_ID']) {
        return array('Unknown', 'PON assignment does not match the OLT.');
    }
    $type = isset($row['PON_TYPE']) ? $row['PON_TYPE'] : '';
    $identity = inventory_identity(isset($row['SN']) ? $row['SN'] : null, $type);
    if ($identity === null || !is_array($cache) || empty($cache['SCANNED_AT']) || !isset($cache['snapshot'][$type])) {
        return array('Unknown', '');
    }
    $slot = filter_var($row['SLOT_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 31)));
    $port = filter_var($row['PORT_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 63)));
    $onu = filter_var($row['PON_ONU_ID'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 0, 'max_range' => 65535)));
    if ($slot === false || $port === false || $onu === false) {
        return array('Unknown', '');
    }
    $index = type2id($slot, $port, $onu);
    $actual = isset($cache['snapshot'][$type][$index]) ? $cache['snapshot'][$type][$index] : null;
    $result = $actual === null ? 'Missing on OLT' : ($actual === $identity ? 'OK' : 'Mismatch');
    $detail = 'Scanned: ' . $cache['SCANNED_AT'];
    if (!empty($cache['LAST_ERROR']) || strtotime($cache['SCANNED_AT']) < time() - 86400) {
        $detail .= ' (stale)';
    }
    if ($actual !== null && $actual !== $identity) {
        $detail .= '; OLT: ' . $actual;
    }
    return array($result, $detail);
}

function inventory_customer_indexes(array $customers) {
    $identities = array();
    $locations = array();
    foreach ($customers as $customer) {
        foreach (array('GPON', 'EPON', 'XGSPON') as $type) {
            $customerType = isset($customer['PON_TYPE']) ? $customer['PON_TYPE'] : null;
            if ($customerType !== null && (($type === 'EPON') !== ($customerType === 'EPON'))) {
                continue;
            }
            $identity = inventory_identity($customer['SN'], $type);
            if ($identity !== null) {
                $identities[$type][$identity][] = $customer['ID'];
            }
        }
        if (isset($customer['OLT_ID'], $customer['SLOT_ID'], $customer['PORT_ID'], $customer['PON_ONU_ID'])) {
            $location = implode('/', array((int) $customer['OLT_ID'], (int) $customer['SLOT_ID'], (int) $customer['PORT_ID'], (int) $customer['PON_ONU_ID']));
            $locations[$location][] = array('id' => $customer['ID'], 'type' => $customer['PON_TYPE']);
        }
    }
    return array($identities, $locations);
}

function inventory_related_customers($type, $identity, $oltId, $slot, $port, $onuId, array $indexes) {
    list($identities, $locations) = $indexes;
    $ids = isset($identities[$type][$identity]) ? $identities[$type][$identity] : array();
    $location = implode('/', array((int) $oltId, (int) $slot, (int) $port, (int) $onuId));
    if (isset($locations[$location])) {
        foreach ($locations[$location] as $entry) {
            $ids[] = $entry['id'];
        }
    }
    return array_unique($ids);
}

function inventory_classify($type, $identity, $oltId, $slot, $port, $onuId, array $indexes, $oltDuplicate) {
    list($identities, $locations) = $indexes;
    $identityMatches = isset($identities[$type][$identity]) ? $identities[$type][$identity] : array();
    $location = implode('/', array((int) $oltId, (int) $slot, (int) $port, (int) $onuId));
    $locationMatches = isset($locations[$location]) ? $locations[$location] : array();
    if ($oltDuplicate || count($identityMatches) > 1 || count($locationMatches) > 1) {
        return 'Duplicate';
    }
    if ($identityMatches && $locationMatches && $identityMatches[0] === $locationMatches[0]['id']) {
        return $locationMatches[0]['type'] === $type ? 'OK' : 'Location conflict';
    }
    if ($identityMatches) {
        return 'Location conflict';
    }
    if ($locationMatches) {
        return 'Serial mismatch';
    }
    return 'Missing from database';
}
