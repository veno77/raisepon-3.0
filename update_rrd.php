<?php
include_once("dbconnect.php");
include_once("classes/snmp_class.php");
include_once("classes/customers_class.php");
include_once("classes/pon_class.php");
require_once __DIR__ . '/classes/olt_temperature.php';

function update_rrd_log_message($message) {
	return '[' . date('Y-m-d H:i:s P') . '] ' . $message;
}

function update_rrd_log($message) {
	error_log(update_rrd_log_message($message));
}

function debug_onu_traffic_enabled($serial) {
	$enabled = strtolower((string) getenv('RASEPON_DEBUG_ONU_TRAFFIC'));
	if (!in_array($enabled, array('1', 'true', 'yes', 'on'), true)) {
		return false;
	}
	$filter = getenv('RASEPON_DEBUG_ONU_SN');
	$normalize = function ($value) {
		return preg_replace('/[^A-Z0-9]/i', '', strtoupper((string) $value));
	};
	return $filter === false || $filter === '' || $normalize($filter) === $normalize($serial);
}

$pollStartedAt = microtime(true);
$pollWorkerBudgetSeconds = max(60, (int) (getenv('RASEPON_POLL_WORKER_BUDGET') ?: 840));
$pollWorkerIp = getenv('RASEPON_POLL_WORKER_IP');
$pollWorkerIp = ($pollWorkerIp === false || $pollWorkerIp === '') ? null : $pollWorkerIp;
$pollWorkers = array();

function wait_for_poll_workers() {
	global $pollWorkers;

	foreach ($pollWorkers as $workerIp => $process) {
		$code = proc_close($process);
		if ($code > 0) {
			update_rrd_log("ONU poll worker for $workerIp exited with code $code.");
		}
	}
	$pollWorkers = array();
}

function start_poll_worker($ip) {
	global $pollWorkers;

	$environment = getenv();
	$environment['RASEPON_POLL_WORKER_IP'] = $ip;
	$process = @proc_open(array(PHP_BINARY, '-f', __FILE__),
		array(0 => array('pipe', 'r'), 1 => STDOUT, 2 => STDERR), $pipes, __DIR__, $environment);
	if (!is_resource($process)) {
		update_rrd_log("Unable to start ONU poll worker for $ip; polling it in this process.");
		return false;
	}
	fclose($pipes[0]);
	$pollWorkers[$ip] = $process;
	return true;
}

if ($pollWorkerIp !== null) {
	$pollWorkerIp = (string) $pollWorkerIp;
	$debugWalks = strtolower((string) getenv('RASEPON_DEBUG_SNMP_WALKS'));
	if (in_array($debugWalks, array('1', 'true', 'yes', 'on'), true)) {
		update_rrd_log("SNMP walk diagnostics enabled for worker $pollWorkerIp.");
	}
	register_shutdown_function(function () use ($pollWorkerIp, $pollStartedAt) {
		update_rrd_log(sprintf('ONU poll worker for %s completed in %.2f seconds.', $pollWorkerIp, microtime(true) - $pollStartedAt));
	});
} else {
	try {
		$pollLock = $db->query("SELECT GET_LOCK('raisepon.update_rrd', 0)")->fetchColumn();
	} catch (PDOException $e) {
		update_rrd_log('Unable to acquire update_rrd lock: ' . $e->getMessage());
		exit(1);
	}
	if ((string) $pollLock !== '1') {
		update_rrd_log('Skipping update_rrd run because another poll is still active.');
		exit(0);
	}
	register_shutdown_function(function () use ($db, $pollStartedAt) {
		wait_for_poll_workers();
		try {
			$db->query("SELECT RELEASE_LOCK('raisepon.update_rrd')");
		} catch (Throwable $e) {
			update_rrd_log('Unable to release update_rrd lock: ' . $e->getMessage());
		}
		update_rrd_log(sprintf('update_rrd completed in %.2f seconds.', microtime(true) - $pollStartedAt));
	});
}

$snmp_obj = new snmp_oid();
$customers_obj = new customers();
$pon_obj = new pon();

$base_rrd = __DIR__ . "/rrd/";

$ip_address_state = array();
$snmp_timeout_counts = array();
$onu_poll_paused_hosts = array();
$onu_status_walks = array();
$onu_device_type_walks = array();
$xgspon_rf_status_walks = array();
$gpon_rf_source_walks = array();
$xgspon_ethernet_index_walks = array();
$gpon_traffic_index_walks = array();
$snmp_timeout_pause_threshold = 3;
$onu_retry_delay_seconds = (int) (getenv('RASEPON_ONU_RETRY_DELAY') !== false ? getenv('RASEPON_ONU_RETRY_DELAY') : 30);
$onu_retry_budget_seconds = (int) (getenv('RASEPON_ONU_RETRY_BUDGET') !== false ? getenv('RASEPON_ONU_RETRY_BUDGET') : 600);
$onu_retry_row_limit = max(0, (int) (getenv('RASEPON_ONU_RETRY_ROW_LIMIT') !== false ? getenv('RASEPON_ONU_RETRY_ROW_LIMIT') : 25));
$onu_poll_delay_ms = max(0, (int) (getenv('RASEPON_ONU_POLL_DELAY_MS') ?: 100));

$snmpget = "/usr/local/bin/snmpget";
if(!is_file($snmpget)) {
	$snmpget = "/usr/bin/snmpget";
}

$insert_list = [];
$update_list = [];

$oid_cache = [];
$snmp_prefetch_values = array();

function get_oid_cached($name, $type) {
    global $snmp_obj, $oid_cache;

    $key = $type . "_" . $name;

    if (!isset($oid_cache[$key])) {
        $oid_cache[$key] = $snmp_obj->get_pon_oid($name, $type);
    }

    return $oid_cache[$key];
}

/*
 * NOTE: session reuse (caching one SNMP object per host/community and
 * calling ->get()/->walk() on it many times) was tested and found to be
 * unreliable on this system - even a freshly created session object only
 * reliably survives a single get()/walk() call before subsequent calls
 * fail with a misleading "Could not open snmp connection" error, even
 * though the host is reachable and answers fine via manual snmpget.
 *
 * To avoid that, we open a brand-new SNMP session for every single
 * get()/walk() call. This mirrors the one pattern that has proven 100%
 * reliable in testing (the original OLT status-check loop, which always
 * created a fresh SNMP object per call).
 */

function new_snmp_session($ip, $community, $timeoutMs = null, $retries = null) {
    if ($timeoutMs === null) {
        $timeoutMs = (int) (getenv('RASEPON_SNMP_TIMEOUT_MS') ?: 1500);
    }
    if ($retries === null) {
        $retries = max(0, (int) (getenv('RASEPON_SNMP_RETRIES') ?: 1));
    }
    $session = new SNMP(SNMP::VERSION_2C, $ip, $community, $timeoutMs * 1000, $retries);
    $session->valueretrieval = SNMP_VALUE_PLAIN;
    $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
    $session->quick_print = true;
    $session->enum_print = true;
    return $session;
}

function record_snmp_timeout($ip, $error) {
    global $snmp_timeout_counts, $onu_poll_paused_hosts, $snmp_timeout_pause_threshold;

    if (stripos($error, 'No response from') === false) {
        return;
    }

    $snmp_timeout_counts[$ip] = isset($snmp_timeout_counts[$ip]) ? $snmp_timeout_counts[$ip] + 1 : 1;
    if ($snmp_timeout_counts[$ip] === $snmp_timeout_pause_threshold) {
        $onu_poll_paused_hosts[$ip] = true;
        update_rrd_log("Pausing ONU polling for $ip after " . $snmp_timeout_counts[$ip] . ' SNMP timeouts this run.');
    }
}

function snmp_get_safe($ip, $community, $oid, $countTimeout = true) {
    $session = new_snmp_session($ip, $community);
    $value = @$session->get($oid);

    if ($value === false) {
        $error = $session->getError() ?: 'No successful response.';
        if ($countTimeout) {
            record_snmp_timeout($ip, $error);
        }
        update_rrd_log("SNMP get failed for $ip oid=$oid: " . $error);
    }

    return $value;
}

function snmp_get_rf_safe($ip, $community, $oid, &$error = null) {
    $timeoutMs = max(100, (int) (getenv('RASEPON_RF_SNMP_TIMEOUT_MS') ?: 1500));
    $retries = max(0, (int) (getenv('RASEPON_RF_SNMP_RETRIES') ?: 0));
    $session = new_snmp_session($ip, $community, $timeoutMs, $retries);
    $value = @$session->get($oid);

    if ($value === false) {
        $error = $session->getError() ?: 'No successful response.';
        update_rrd_log("SNMP RF get failed for $ip oid=$oid: " . $error);
    }

    return $value;
}

// Batched get for multiple OIDs in one round-trip (used for ethernet octets)
function snmp_get_multi_safe($ip, $community, array $oids, $countTimeout = true) {
    $session = new_snmp_session($ip, $community);
    $values = @$session->get($oids);

    $byOid = array();
    if (is_array($values)) {
        foreach ($values as $oid => $value) {
            $byOid[ltrim((string) $oid, '.')] = $value;
        }
    }
    $result = array();
    $missing = array();
    foreach ($oids as $oid) {
        $key = ltrim($oid, '.');
        if (array_key_exists($key, $byOid) && $byOid[$key] !== false && $byOid[$key] !== null) {
            $result[] = $byOid[$key];
        } else {
            $result[] = false;
            $missing[] = $oid;
        }
    }
    $error = $session->getError();
    if ($missing || $error) {
        if ($countTimeout) {
            record_snmp_timeout($ip, $error);
        }
        update_rrd_log("SNMP multi-get failed or returned incomplete results for $ip oids=" . implode(',', $missing ?: $oids)
            . ': ' . ($error ?: 'Missing or invalid response OIDs.'));
    }
    return $result;
}

function snmp_prefetch_multi_safe($ip, $community, array $oids, array $bases = array()) {
    global $snmp_prefetch_values, $onu_poll_paused_hosts;

    $uniqueOids = array_values(array_unique($oids));
    $useWalkPrefetch = strtolower((string) getenv('RASEPON_USE_WALK_PREFETCH'));
    if (in_array($useWalkPrefetch, array('1', 'true', 'yes', 'on'), true)) {
        foreach (array_values(array_unique($bases)) as $base) {
            if (!empty($onu_poll_paused_hosts[$ip])) {
                break;
            }
            $walk = snmp_walk_safe($ip, $community, $base, false, false, 'onu-metric-prefetch');
            if (!is_array($walk)) {
                continue;
            }
            foreach ($walk as $oid => $value) {
                $snmp_prefetch_values[$ip . '|' . ltrim((string) $oid, '.')] = $value;
            }
        }
    }
    $uniqueOids = array_values(array_filter($uniqueOids, function ($oid) use ($ip, $snmp_prefetch_values) {
        return !array_key_exists($ip . '|' . ltrim($oid, '.'), $snmp_prefetch_values);
    }));
    $chunkSize = max(1, (int) (getenv('RASEPON_SNMP_PREFETCH_CHUNK') ?: 5));
    $batchDelayMs = max(0, (int) (getenv('RASEPON_SNMP_PREFETCH_DELAY_MS') ?: 50));
    foreach (array_chunk($uniqueOids, $chunkSize) as $chunk) {
        if (!empty($onu_poll_paused_hosts[$ip])) {
            foreach ($chunk as $oid) {
                $snmp_prefetch_values[$ip . '|' . ltrim($oid, '.')] = false;
            }
            continue;
        }
        $values = snmp_get_multi_safe($ip, $community, $chunk);
        foreach ($chunk as $index => $oid) {
            $snmp_prefetch_values[$ip . '|' . ltrim($oid, '.')] = $values[$index] ?? false;
        }
        $allFailed = $values !== array() && count(array_filter($values, function ($value) {
            return $value !== false;
        })) === 0;
        if ($allFailed) {
            $failedKey = ltrim($chunk[0], '.');
            $onu_poll_paused_hosts[$ip] = true;
            update_rrd_log("Pausing ONU polling for $ip after prefetch failed at $failedKey; remaining ONUs will be retried next run.");
            break;
        }
        if ($batchDelayMs > 0) {
            usleep($batchDelayMs * 1000);
        }
    }
}

function snmp_get_multi_prefetched($ip, $community, array $oids) {
    global $snmp_prefetch_values;

    $result = array();
    foreach ($oids as $oid) {
        $key = $ip . '|' . ltrim($oid, '.');
        if (!array_key_exists($key, $snmp_prefetch_values)) {
            return snmp_get_multi_safe($ip, $community, $oids);
        }
        $result[] = $snmp_prefetch_values[$key];
    }
    return $result;
}

function snmp_walk_safe($ip, $community, $oid, $logFailure = true, $countTimeout = true, $phase = 'generic') {
    $startedAt = microtime(true);
    $session = new_snmp_session($ip, $community);
    $value = @$session->walk($oid);
    $debugEnabled = strtolower((string) getenv('RASEPON_DEBUG_SNMP_WALKS'));
    if (in_array($debugEnabled, array('1', 'true', 'yes', 'on'), true)) {
        update_rrd_log(sprintf(
            'SNMP walk timing phase=%s host=%s oid=%s duration=%.3fs rows=%s error=%s',
            $phase,
            $ip,
            $oid,
            microtime(true) - $startedAt,
            is_array($value) ? (string) count($value) : 'null',
            $session->getError() ?: 'none'
        ));
    }

    if (!is_array($value)) {
        if ($countTimeout) {
            record_snmp_timeout($ip, (string) $session->getError());
        }
        if ($logFailure) {
            update_rrd_log("SNMP walk failed for $ip oid=$oid");
        }
    }

    return $value;
}

// One walk per OLT and PON type replaces a status GET per ONU. A false return
// (walk failed or ONU absent from it) tells the caller to fall back to a GET.
function onu_status_from_walk($ip, $community, $ponType, $statusOid, $onuIndex) {
    global $onu_status_walks;

    $key = $ip . '|' . $ponType;
    if (!isset($onu_status_walks[$key])) {
        $onu_status_walks[$key] = array();
        $walk = snmp_walk_safe($ip, $community, $statusOid, true, false, 'onu-status');
        if (is_array($walk)) {
            foreach ($walk as $oid => $value) {
                $oid = (string) $oid;
                $dot = strrpos($oid, '.');
                $onu_status_walks[$key][$dot === false ? $oid : substr($oid, $dot + 1)] = $value;
            }
        }
    }

    return $onu_status_walks[$key][(string) $onuIndex] ?? false;
}

function onu_device_type_from_walk($ip, $community, $ponType, $deviceTypeOid, $deviceTypeIndex) {
	global $onu_device_type_walks;

	$key = $ip . '|' . $community . '|' . $ponType . '|' . $deviceTypeOid;
	if (!array_key_exists($key, $onu_device_type_walks)) {
		$values = array();
		$walk = snmp_walk_safe($ip, $community, $deviceTypeOid, false, false, 'onu-device-type');
		$prefix = ltrim($deviceTypeOid, '.') . '.';
		if (is_array($walk)) {
			foreach ($walk as $oid => $value) {
				$oid = ltrim((string) $oid, '.');
				if (strpos($oid, $prefix) === 0) {
					$values[substr($oid, strlen($prefix))] = $value;
				}
			}
		}
		$onu_device_type_walks[$key] = $values;
	}

	$value = $onu_device_type_walks[$key][(string) $deviceTypeIndex] ?? false;
	return is_scalar($value) ? (string) $value : false;
}

function xgspon_rf_index_available($ip, $community, $statusOid, $rfIndex) {
    global $xgspon_rf_status_walks;

    $key = $ip . '|' . $community . '|' . $statusOid;
    if (!array_key_exists($key, $xgspon_rf_status_walks)) {
        $walk = snmp_walk_safe($ip, $community, $statusOid, true, true, 'xgspon-rf-index');
    	if (!is_array($walk)) {
    		return null;
    	}
    	$indexes = array();
    	$prefix = ltrim($statusOid, '.') . '.';
    	foreach ($walk as $oid => $value) {
    		$oid = ltrim((string) $oid, '.');
    		if (strpos($oid, $prefix) === 0) {
    			$indexes[substr($oid, strlen($prefix))] = $value;
    		}
    	}
    	$xgspon_rf_status_walks[$key] = $indexes;
    }

    $rfIndex = (string) $rfIndex;
    if (array_key_exists($rfIndex, $xgspon_rf_status_walks[$key])) {
    	return $rfIndex;
    }
    $onuPrefix = substr($rfIndex, 0, strrpos($rfIndex, '.') + 1);
    foreach ($xgspon_rf_status_walks[$key] as $availableIndex => $value) {
    	if (strpos((string) $availableIndex, $onuPrefix) === 0) {
    		return (string) $availableIndex;
    	}
    }
    return false;
}

function gpon_rf_source($ip, $community, $rfIndex) {
	global $gpon_rf_source_walks;

	$candidates = array(
		array(
			'status_oid' => get_oid_cached('onu_rf_status_oid', 'GPON'),
			'power_oid' => get_oid_cached('onu_rf_rx_power_oid', 'GPON'),
		),
		array(
			'status_oid' => get_oid_cached('onu_rf_status_legacy_oid', 'GPON'),
			'power_oid' => get_oid_cached('onu_rf_rx_power_legacy_oid', 'GPON'),
		),
	);
	$capabilityKey = $ip . '|' . $community . '|gpon-rf-capability';
	$candidateIndexes = array(0, 1);
	if (array_key_exists($capabilityKey, $gpon_rf_source_walks)) {
		$preferred = $gpon_rf_source_walks[$capabilityKey];
		if ($preferred === false) {
			return false;
		}
		$candidate = $candidates[$preferred];
		return array(
			'index' => (string) $rfIndex,
			'status_oid' => $candidate['status_oid'],
			'power_oid' => $candidate['power_oid'],
		);
	}
	foreach ($candidateIndexes as $candidateIndex) {
		$candidate = $candidates[$candidateIndex];
		$statusOid = $candidate['status_oid'];
		$key = $ip . '|' . $community . '|' . $statusOid;
		if (isset($gpon_rf_source_walks[$key]) && $gpon_rf_source_walks[$key] === false) {
			continue;
		}
		$statusOidIndex = $statusOid . '.' . $rfIndex;
		$debugEnabled = strtolower((string) getenv('RASEPON_DEBUG_SNMP_WALKS'));
		$startedAt = microtime(true);
		$status = snmp_get_rf_safe($ip, $community, $statusOidIndex);
		if (in_array($debugEnabled, array('1', 'true', 'yes', 'on'), true)) {
			update_rrd_log(sprintf(
				'SNMP get timing phase=gpon-rf-capability host=%s oid=%s duration=%.3fs error=%s',
				$ip,
				$statusOidIndex,
				microtime(true) - $startedAt,
				$status === false ? 'failed' : 'none'
			));
		}
		if ($status !== false) {
			$gpon_rf_source_walks[$capabilityKey] = $candidateIndex;
			$gpon_rf_source_walks[$key] = true;
			return array(
				'index' => (string) $rfIndex,
				'status_oid' => $candidate['status_oid'],
				'power_oid' => $candidate['power_oid'],
			);
		}
		$gpon_rf_source_walks[$key] = false;
	}
	if (!isset($gpon_rf_source_walks[$capabilityKey])) {
		$gpon_rf_source_walks[$capabilityKey] = false;
	}
	return false;
}

function xgspon_ethernet_indexes($ip, $community, $statsOid, $ponIfIndex, $onuId) {
    global $xgspon_ethernet_index_walks;

    $key = $ip . '|' . $community . '|' . $statsOid;
    if (!array_key_exists($key, $xgspon_ethernet_index_walks)) {
        $walk = snmp_walk_safe($ip, $community, $statsOid, true, false, 'xgspon-ethernet-index');
        if (!is_array($walk)) {
            return null;
        }
        $indexes = array();
        $prefix = ltrim($statsOid, '.') . '.';
        foreach ($walk as $oid => $value) {
            $oid = ltrim((string) $oid, '.');
            if (strpos($oid, $prefix) === 0) {
                $indexes[] = substr($oid, strlen($prefix));
            }
        }
        $xgspon_ethernet_index_walks[$key] = $indexes;
    }

    $onuPrefix = $ponIfIndex . '.' . $onuId . '.';
    $result = array();
    foreach ($xgspon_ethernet_index_walks[$key] as $index) {
        if (strpos($index, $onuPrefix) === 0) {
            $result[] = $index;
        }
    }
    sort($result, SORT_NATURAL);
    return $result;
}

function gpon_traffic_index_available($ip, $community, $statsOid, $onuIndex) {
    global $gpon_traffic_index_walks;

    $key = $ip . '|' . $community . '|' . $statsOid;
    if (!array_key_exists($key, $gpon_traffic_index_walks)) {
        $walk = snmp_walk_safe($ip, $community, $statsOid, true, false, 'gpon-traffic-index');
        if (!is_array($walk)) {
            $gpon_traffic_index_walks[$key] = array();
            return false;
        }
        $indexes = array();
        $prefix = ltrim($statsOid, '.') . '.';
        foreach ($walk as $oid => $value) {
            $oid = ltrim((string) $oid, '.');
            if (strpos($oid, $prefix) === 0) {
                $indexes[substr($oid, strlen($prefix))] = true;
            }
        }
        $gpon_traffic_index_walks[$key] = $indexes;
    }

    return array_key_exists((string) $onuIndex, $gpon_traffic_index_walks[$key]);
}

function xgspon_temperature_readings($ip, $community) {
    $descriptionOid = get_oid_cached('olt_temp_description_oid', 'XGSPON_OLT');
    $descriptions = snmp_walk_safe($ip, $community, $descriptionOid, true, true, 'xgspon-temperature');
    if (!is_array($descriptions)) {
        return false;
    }

    $sensors = xgspon_temperature_sensors($descriptions, $descriptionOid);
    if (!$sensors) {
        update_rrd_log("No XGS-PON temperature sensors found for $ip");
        return false;
    }
    $readings = array();
    foreach ($sensors as $index => $description) {
        $value = snmp_get_safe($ip, $community, get_oid_cached('olt_temp_oid', 'XGSPON_OLT') . '.' . $index);
        if (!is_numeric($value) || !is_finite((float) $value)) {
            update_rrd_log("Invalid or unavailable XGS-PON temperature for $ip sensor=$index");
            $value = null;
        }
        $readings[$index] = $value;
    }
    return array($sensors, $readings);
}

function prepare_xgspon_temperature_rrd($file) {
    $info = rrd_info($file);
    if (!is_array($info) || !array_key_exists('ds[temp].min', $info) || !array_key_exists('ds[temp].max', $info)) {
        update_rrd_log("Unable to read temperature RRD bounds for $file: " . rrd_error());
        return false;
    }
    $min = $info['ds[temp].min'];
    $max = $info['ds[temp].max'];
    if ((is_numeric($min) && is_finite((float) $min)) || (is_numeric($max) && is_finite((float) $max))) {
        if (!rrd_tune($file, array('--minimum', 'temp:U', '--maximum', 'temp:U'))) {
            update_rrd_log("Unable to tune temperature RRD bounds for $file: " . rrd_error());
            return false;
        }
    }
    return true;
}

function update_temperature_rrd($file, $temperature, $unbounded) {
    if (!is_file($file)) {
        $opts = array("--step", "300", "--start", "0",
            $unbounded ? "DS:temp:GAUGE:1800:U:U" : "DS:temp:GAUGE:1800:0:100",
            "RRA:AVERAGE:0.5:1:600",
            "RRA:AVERAGE:0.5:6:700",
            "RRA:AVERAGE:0.5:24:775",
            "RRA:AVERAGE:0.5:288:797",
            "RRA:MAX:0.5:1:600",
            "RRA:MAX:0.5:6:700",
            "RRA:MAX:0.5:24:775",
            "RRA:MAX:0.5:288:797"
        );
        if (!rrd_create($file, $opts)) {
            update_rrd_log("Unable to create temperature RRD $file: " . rrd_error());
            return;
        }
    } elseif ($unbounded && !prepare_xgspon_temperature_rrd($file)) {
        return;
    }

    $value = $temperature === null ? 'U' : $temperature;
    if (!rrd_update($file, array("N:$value"))) {
        update_rrd_log("Unable to update temperature RRD $file: " . rrd_error());
    }
}

try {
	$conn = db_connect::getInstance();
	$result = $conn->db->query("SELECT OLT.ID, OLT.NAME, OLT.MODEL, INET_NTOA(OLT.IP_ADDRESS) AS IP_ADDRESS, OLT.RO, OLT.RW, OLT_MODEL.TYPE FROM OLT LEFT JOIN OLT_MODEL ON OLT.MODEL = OLT_MODEL.ID");
} catch (PDOException $e) {
	$error = "Connection Failed:" . $e->getMessage() . "\n";
	return $error;
}
$oltStatusCacheStmt = $db->prepare("INSERT INTO OLT_STATUS_CACHE (OLT_ID, STATUS, POLLED_AT) VALUES (:id, :status, NOW()) ON DUPLICATE KEY UPDATE STATUS = VALUES(STATUS), TEMPERATURE = IF(VALUES(STATUS) = 'online', TEMPERATURE, NULL), CPU_LOAD = IF(VALUES(STATUS) = 'online', CPU_LOAD, NULL), UPTIME_TICKS = IF(VALUES(STATUS) = 'online', UPTIME_TICKS, NULL), POLLED_AT = VALUES(POLLED_AT)");
$unknownOnuCacheStmt = $db->prepare("INSERT INTO ONU_STATUS_CACHE (CUSTOMERS_ID, STATUS, OFFLINE_REASON, POLLED_AT) SELECT ID, 'unknown', NULL, NOW() FROM CUSTOMERS WHERE OLT = :olt ON DUPLICATE KEY UPDATE STATUS = VALUES(STATUS), OFFLINE_REASON = NULL, POLLED_AT = VALUES(POLLED_AT)");
while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
	if ($pollWorkerIp !== null && $row['IP_ADDRESS'] !== $pollWorkerIp) {
		continue;
	}
	$ip_address = $row["IP_ADDRESS"];
	$olt_status_type = $row['TYPE'] === 'XGSPON' ? 'XGSPON_OLT' : 'OLT';	$olt_status_oid = get_oid_cached("olt_status_oid", $olt_status_type);
	$olt_status = snmp_get_safe($row['IP_ADDRESS'], $row['RO'], $olt_status_oid);
	if (!empty($olt_status)) {
		$ip_address_state[$ip_address] = "up";
		$cacheStatus = 'online';
	}else {
		$ip_address_state[$ip_address] = "down";
		$cacheStatus = 'offline';
	}
	$oltStatusCacheStmt->execute(array(':id' => $row['ID'], ':status' => $cacheStatus));
	if ($cacheStatus === 'offline') {
		$unknownOnuCacheStmt->execute(array(':olt' => $row['ID']));
	}
}

$rx_map = [];
try {
	$res = $db->query("SELECT CUSTOMERS_ID, RX_POWER FROM ONU_RX_POWER");
} catch (PDOException $e) {
	echo update_rrd_log_message("Connection Failed:" . $e->getMessage()) . "\n";
	exit;
}

foreach ($res as $r) {
    $rx_map[$r['CUSTOMERS_ID']] = $r['RX_POWER'];
}

try {
	$result = $db->query("SELECT CUSTOMERS.ID as ID, CUSTOMERS.NAME, CUSTOMERS.ADDRESS, SN, SERVICE_PROFILE.PORTS, SERVICE_PROFILE.HGU, SERVICE_PROFILE.RF, OLT.NAME as OLT_NAME, INET_NTOA(OLT.IP_ADDRESS) as IP_ADDRESS, OLT.RO as RO, OLT_MODEL.TYPE, PON.NAME as PON_NAME, PON.PORT_ID as PORT_ID, PON.SLOT_ID as SLOT_ID, PON.CARDS_MODEL_ID, CARDS_MODEL.PON_TYPE, PON_ONU_ID from CUSTOMERS LEFT JOIN SERVICES on CUSTOMERS.SERVICE=SERVICES.ID LEFT JOIN SERVICE_PROFILE on SERVICES.SERVICE_PROFILE_ID=SERVICE_PROFILE.ID LEFT JOIN OLT on CUSTOMERS.OLT=OLT.ID LEFT JOIN OLT_MODEL on OLT.MODEL=OLT_MODEL.ID LEFT JOIN PON on CUSTOMERS.PON_PORT=PON.ID LEFT JOIN CARDS_MODEL on PON.CARDS_MODEL_ID=CARDS_MODEL.ID");
} catch (PDOException $e) {
	echo update_rrd_log_message("Connection Failed:" . $e->getMessage()) . "\n";
	exit;
}

$onuStatusCacheStmt = $db->prepare('INSERT INTO ONU_STATUS_CACHE (CUSTOMERS_ID, STATUS, OFFLINE_REASON, POLLED_AT) VALUES (:id, :status, :reason, NOW()) ON DUPLICATE KEY UPDATE STATUS = VALUES(STATUS), OFFLINE_REASON = VALUES(OFFLINE_REASON), POLLED_AT = VALUES(POLLED_AT)');
$onuDistanceCacheStmt = $db->prepare('INSERT INTO ONU_DIST (CUSTOMERS_ID, DIST) VALUES (:id, :distance) ON DUPLICATE KEY UPDATE DIST = VALUES(DIST)');
$onuDeviceTypeStmt = $db->prepare('UPDATE CUSTOMERS SET DEVICE_TYPE = :device_type WHERE ID = :id AND (DEVICE_TYPE IS NULL OR DEVICE_TYPE <> :current_device_type)');

// Hosts paused by the timeout breaker get a second chance after a cool-down,
// so their ONUs are not left stale for the whole polling interval.
// One worker process per OLT IP polls that OLT's ONUs, so OLTs run in parallel
// while each OLT is still polled sequentially by a single process.
$pendingOnuRows = $result->fetchAll(PDO::FETCH_ASSOC);
$debugOnuFilter = getenv('RASEPON_DEBUG_ONU_SN');
$debugOnuEnabled = strtolower((string) getenv('RASEPON_DEBUG_ONU_TRAFFIC'));
if (in_array($debugOnuEnabled, array('1', 'true', 'yes', 'on'), true)) {
	$debugMatches = array();
	$normalizeSerial = function ($value) {
		return preg_replace('/[^A-Z0-9]/i', '', strtoupper((string) $value));
	};
	foreach ($pendingOnuRows as $debugRow) {
		if ($debugOnuFilter === false || $debugOnuFilter === '' ||
			$normalizeSerial($debugOnuFilter) === $normalizeSerial($debugRow['SN'])) {
			$debugMatches[] = array(
				'sn' => $debugRow['SN'],
				'olt' => $debugRow['IP_ADDRESS'],
				'pon_type' => $debugRow['PON_TYPE'],
				'slot' => $debugRow['SLOT_ID'],
				'port' => $debugRow['PORT_ID'],
				'onu' => $debugRow['PON_ONU_ID'],
				'olt_state' => isset($ip_address_state[$debugRow['IP_ADDRESS']])
					? $ip_address_state[$debugRow['IP_ADDRESS']]
					: 'unknown',
			);
		}
	}
	$debugDatabase = $db->query('SELECT DATABASE() AS name, @@hostname AS host, @@port AS port')->fetch(PDO::FETCH_ASSOC);
	update_rrd_log('ONU debug selection: ' . json_encode(array(
		'filter' => $debugOnuFilter === false ? null : $debugOnuFilter,
		'matches' => $debugMatches,
		'total_rows' => count($pendingOnuRows),
		'configured_host' => getenv('RASEPON_DB_HOST') ?: 'localhost',
		'configured_database' => getenv('RASEPON_DB_NAME') ?: 'raisepon',
		'connected_database' => $debugDatabase ?: null,
	), JSON_UNESCAPED_SLASHES));
}
if ($pollWorkerIp !== null) {
	$pendingOnuRows = array_values(array_filter($pendingOnuRows, function ($onuRow) use ($pollWorkerIp) {
		return $onuRow['IP_ADDRESS'] === $pollWorkerIp;
	}));
} elseif (getenv('RASEPON_POLL_PARALLEL') !== '0') {
	$inProcessRows = array();
	$workerStarted = array();
	foreach ($pendingOnuRows as $onuRow) {
		$workerIp = (string) $onuRow['IP_ADDRESS'];
		if ($workerIp === '') {
			$inProcessRows[] = $onuRow;
			continue;
		}
		if (!isset($workerStarted[$workerIp])) {
			$workerStarted[$workerIp] = ($ip_address_state[$workerIp] ?? 'down') !== 'up' || start_poll_worker($workerIp);
		}
		if (!$workerStarted[$workerIp]) {
			$inProcessRows[] = $onuRow;
		}
	}
	$pendingOnuRows = $inProcessRows;
}

$prefetchOidsByHost = array();
$prefetchBasesByHost = array();
foreach ($pendingOnuRows as $prefetchRow) {
	$ip = (string) ($prefetchRow['IP_ADDRESS'] ?? '');
	if ($ip === '' || ($ip_address_state[$ip] ?? 'down') !== 'up' || empty($prefetchRow['PON_TYPE']) ||
		$prefetchRow['SLOT_ID'] === null) {
		continue;
	}
	$bigIndex = $customers_obj->type2id(
		$prefetchRow['SLOT_ID'],
		$prefetchRow['PORT_ID'],
		$prefetchRow['PON_ONU_ID']
	);
	$statusBaseOid = get_oid_cached('onu_status_oid', $prefetchRow['PON_TYPE']);
	$status = onu_status_from_walk(
		$ip,
		$prefetchRow['RO'],
		$prefetchRow['PON_TYPE'],
		$statusBaseOid,
		$bigIndex
	);
	$prefetchKey = $ip . '|' . $prefetchRow['RO'];
	$prefetchBasesByHost[$prefetchKey][] = get_oid_cached('olt_rx_power_oid', $prefetchRow['PON_TYPE']);
	$prefetchBasesByHost[$prefetchKey][] = get_oid_cached('onu_recv_power_oid', $prefetchRow['PON_TYPE']);
	$prefetchBasesByHost[$prefetchKey][] = $prefetchRow['PON_TYPE'] === 'EPON'
		? get_oid_cached('dot3MpcpRoundTripTime', 'OLT')
		: get_oid_cached('onu_register_distance_oid', $prefetchRow['PON_TYPE']);
	if ((string) $status !== '1') {
		if (in_array((string) $status, array('2', '3'), true)) {
			$prefetchOidsByHost[$prefetchKey][] = get_oid_cached(
				'onu_offline_reason_oid',
				$prefetchRow['PON_TYPE']
			) . '.' . $bigIndex;
		}
		continue;
	}
	$trafficId = $prefetchRow['SLOT_ID'] * 10000000 +
		$prefetchRow['PORT_ID'] * 100000 + $prefetchRow['PON_ONU_ID'];
	$portIndex = null;
	$trafficIds = array();
	if ($prefetchRow['PON_TYPE'] === 'GPON') {
		$portIndex = $prefetchRow['PON_ONU_ID'] < 100
			? $prefetchRow['SLOT_ID'] * 10000000 + $prefetchRow['PORT_ID'] * 100000 +
				$prefetchRow['PON_ONU_ID'] * 1000 + 1
			: (3 << 28) + ($prefetchRow['SLOT_ID'] * 10000000 +
				$prefetchRow['PORT_ID'] * 100000 + ($prefetchRow['PON_ONU_ID'] % 100) * 1000 + 1);
		if (gpon_traffic_index_available(
			$ip,
			$prefetchRow['RO'],
			get_oid_cached('gponRmtOnuDevTxOct', 'GPON'),
			$trafficId
		) === true) {
			$trafficIds = array(
				get_oid_cached('gponRmtOnuDevTxOct', 'GPON') . '.' . $trafficId,
				get_oid_cached('gponRmtOnuDevRxOct', 'GPON') . '.' . $trafficId,
			);
			$prefetchBasesByHost[$ip . '|' . $prefetchRow['RO']][] = get_oid_cached('gponRmtOnuDevTxOct', 'GPON');
			$prefetchBasesByHost[$ip . '|' . $prefetchRow['RO']][] = get_oid_cached('gponRmtOnuDevRxOct', 'GPON');
		}
	} elseif ($prefetchRow['PON_TYPE'] === 'XGSPON') {
		$ponIfIndex = $snmp_obj->type3ponid($prefetchRow['SLOT_ID'], $prefetchRow['PORT_ID']);
		$portIndex = $snmp_obj->RmtOnuIntId(
			$prefetchRow['SLOT_ID'],
			$prefetchRow['PORT_ID'],
			$prefetchRow['PON_ONU_ID'],
			1
		);
		$trafficIndex = $ponIfIndex . '.' . $prefetchRow['PON_ONU_ID'];
		$trafficIds = array(
			get_oid_cached('gponRmtOnuXDevTxOct', 'XGSPON') . '.' . $trafficIndex,
			get_oid_cached('gponRmtOnuXDevRxOct', 'XGSPON') . '.' . $trafficIndex,
		);
		$prefetchBasesByHost[$ip . '|' . $prefetchRow['RO']][] = get_oid_cached('gponRmtOnuXDevTxOct', 'XGSPON');
		$prefetchBasesByHost[$ip . '|' . $prefetchRow['RO']][] = get_oid_cached('gponRmtOnuXDevRxOct', 'XGSPON');
	} else {
		$portIndex = $trafficId;
		$trafficIds = array(
			get_oid_cached('ifHCInOctets', 'OLT') . '.' . $bigIndex,
			get_oid_cached('ifHCOutOctets', 'OLT') . '.' . $bigIndex,
		);
		$prefetchBasesByHost[$ip . '|' . $prefetchRow['RO']][] = get_oid_cached('ifHCInOctets', 'OLT');
		$prefetchBasesByHost[$ip . '|' . $prefetchRow['RO']][] = get_oid_cached('ifHCOutOctets', 'OLT');
	}
	$oids = array_merge($trafficIds, array(
		get_oid_cached('olt_rx_power_oid', $prefetchRow['PON_TYPE']) . '.' . $bigIndex,
		get_oid_cached('onu_recv_power_oid', $prefetchRow['PON_TYPE']) . '.' . $portIndex,
	));
	$oids[] = $prefetchRow['PON_TYPE'] === 'EPON'
		? get_oid_cached('dot3MpcpRoundTripTime', 'OLT') . '.' . $bigIndex
		: get_oid_cached('onu_register_distance_oid', $prefetchRow['PON_TYPE']) . '.' . $bigIndex;
	$prefetchOidsByHost[$prefetchKey] = array_merge(
		$prefetchOidsByHost[$prefetchKey] ?? array(),
		$oids
	);

	if ($prefetchRow['HGU'] === 'Yes' && $prefetchRow['PON_TYPE'] !== 'XGSPON') {
		continue;
	}
	$ethernetIndexes = array();
	if ($prefetchRow['PON_TYPE'] === 'XGSPON') {
		$discovered = xgspon_ethernet_indexes(
			$ip,
			$prefetchRow['RO'],
			get_oid_cached('uni_octets_in_ethernet_oid', 'XGSPON'),
			$snmp_obj->type3ponid($prefetchRow['SLOT_ID'], $prefetchRow['PORT_ID']),
			$prefetchRow['PON_ONU_ID']
		);
		if (is_array($discovered)) {
			$ethernetIndexes = $discovered;
		}
	} else {
		for ($port = 1; $port <= (int) $prefetchRow['PORTS']; $port++) {
			$ethernetIndexes[] = $port;
		}
	}
	foreach ($ethernetIndexes as $ethernetIndex) {
		$ethernetIndex = (string) $ethernetIndex;
		$dot = strrpos($ethernetIndex, '.');
		$portId = (int) ($dot === false ? $ethernetIndex : substr($ethernetIndex, $dot + 1));
		$ethernetId = $prefetchRow['SLOT_ID'] * 10000000 +
			$prefetchRow['PORT_ID'] * 100000 + $prefetchRow['PON_ONU_ID'] * 1000 + $portId;
		if ($prefetchRow['PON_TYPE'] === 'GPON') {
			$ethernetId = $portIndex + $portId - 1;
		} elseif ($prefetchRow['PON_TYPE'] === 'XGSPON') {
			$ethernetId = $ethernetIndex;
		}
		$prefetchOidsByHost[$prefetchKey][] = get_oid_cached(
			'uni_octets_in_ethernet_oid',
			$prefetchRow['PON_TYPE']
		) . '.' . $ethernetId;
		$prefetchOidsByHost[$prefetchKey][] = get_oid_cached(
			'uni_octets_out_ethernet_oid',
			$prefetchRow['PON_TYPE']
		) . '.' . $ethernetId;
	}
	$prefetchBasesByHost[$prefetchKey][] = get_oid_cached('uni_octets_in_ethernet_oid', $prefetchRow['PON_TYPE']);
	$prefetchBasesByHost[$prefetchKey][] = get_oid_cached('uni_octets_out_ethernet_oid', $prefetchRow['PON_TYPE']);
}
foreach ($prefetchOidsByHost as $prefetchKey => $prefetchOids) {
	list($prefetchIp, $prefetchCommunity) = explode('|', $prefetchKey, 2);
	snmp_prefetch_multi_safe(
		$prefetchIp,
		$prefetchCommunity,
		$prefetchOids,
		$prefetchBasesByHost[$prefetchKey] ?? array()
	);
}

for ($onuPass = 1; $onuPass <= 2; $onuPass++) {
$deferredOnuRows = array();
foreach ($pendingOnuRows as $row) {
	if ((microtime(true) - $pollStartedAt) >= $pollWorkerBudgetSeconds) {
		$workerHost = $pollWorkerIp ?: ($row['IP_ADDRESS'] ?? 'unknown');
		update_rrd_log(sprintf(
			'Stopping ONU worker for %s after %.0f seconds; remaining ONUs will be polled next run.',
			$workerHost,
			microtime(true) - $pollStartedAt
		));
		break;
	}
	if (!empty($onu_poll_paused_hosts[$row['IP_ADDRESS']])) {
		$deferredOnuRows[] = $row;
		continue;
	}

	$id = $row['ID'];
	$pon_type = $row['PON_TYPE'];
	$hgu = $row['HGU'];

	$big_onu_id = null; // reset every iteration to avoid stale values leaking across rows

	$catv_input_id = $row['SLOT_ID'] * 10000000 + $row['PORT_ID'] * 100000 + $row['PON_ONU_ID'] * 1000 + 160;
	$rf = $row['RF'];
	$sn = $row["SN"];
	$ip_address = $row["IP_ADDRESS"];

	// Skip customers with no PON port assigned - nothing valid to poll
	if (empty($row['PON_TYPE']) || $row['SLOT_ID'] === null) {
		continue;
	}

	$big_onu_id = $customers_obj->type2id($row['SLOT_ID'], $row['PORT_ID'], $row['PON_ONU_ID']);

	if ($row['PON_TYPE'] == "GPON") {

		if ($row['PON_ONU_ID'] < 100) {
			$index_2 = 10000000 * $row['SLOT_ID'] + 100000 * $row['PORT_ID'] + 1000 * $row['PON_ONU_ID'] + 1;
		}else{
			$index_2 = (3<<28)+(10000000 * $row['SLOT_ID'] + 100000 * $row['PORT_ID'] + 1000 * ($row['PON_ONU_ID']%100) + 1);
		}
		$catv_input_id = $index_2;
	}
	$traffic_in_oid = null;
	$traffic_out_oid = null;
	if ($row['PON_TYPE'] == "GPON") {
		$traffic_id = $row['SLOT_ID'] * 10000000 + $row['PORT_ID'] * 100000 + $row['PON_ONU_ID'];
		$traffic_in_oid = get_oid_cached("gponRmtOnuDevTxOct", "GPON") . "." . $traffic_id;
		$traffic_out_oid = get_oid_cached("gponRmtOnuDevRxOct", "GPON") . "." . $traffic_id;
	}
	if ($row['PON_TYPE'] == "XGSPON") {
		$interface_pon = "010";
		$slot = str_pad(decbin($row['SLOT_ID']),5, "0", STR_PAD_LEFT);
		$pon_port = str_pad(decbin($row['PORT_ID']), 6, "0", STR_PAD_LEFT);
		$onu_id = str_pad(decbin($row['PON_ONU_ID']), 10, "0", STR_PAD_LEFT);
		$onu_port_id = str_pad(decbin("1"), 8, "0", STR_PAD_LEFT);
		$index_2 = bindec($interface_pon . $slot . $pon_port . $onu_id . $onu_port_id);
		$catv_input_id = $snmp_obj->RmtOnuXCatvId($row['SLOT_ID'], $row['PORT_ID'], $row['PON_ONU_ID']);
		$traffic_pon_index = $snmp_obj->type3ponid($row['SLOT_ID'], $row['PORT_ID']);
		$traffic_index = $traffic_pon_index . "." . $row['PON_ONU_ID'];
		$traffic_in_oid = get_oid_cached("gponRmtOnuXDevTxOct", "XGSPON") . "." . $traffic_index;
		$traffic_out_oid = get_oid_cached("gponRmtOnuXDevRxOct", "XGSPON") . "." . $traffic_index;
	}

	if ($row['PON_TYPE'] == "EPON") {
		$index_2 = $row['SLOT_ID'] * 10000000 + $row['PORT_ID'] * 100000 + $row['PON_ONU_ID'];
	}
	if ($row['PON_TYPE'] === "EPON") {
		$traffic_in_oid = get_oid_cached("ifHCInOctets", "OLT") . "." . $big_onu_id;
		$traffic_out_oid = get_oid_cached("ifHCOutOctets", "OLT") . "." . $big_onu_id;
	}
	$olt_ip_address = $row["IP_ADDRESS"];
	$error = "0";
	$rrd_power = dirname(__FILE__) . "/rrd/" . $sn . "_power.rrd";
	if(!is_file($rrd_power)) {
		$customers_obj = new customers();
		$customers_obj->setSn($sn);
		$error = $customers_obj->onu_power_rrd();
		if (!empty($error)) {
			return $error;
		}
	}
	$rrd_traffic = dirname(__FILE__) . "/rrd/" . $sn . "_traffic.rrd";
	if (!is_file($rrd_traffic)) {
		$customers_obj = new customers();
		$customers_obj->setSn($sn);
		$error = $customers_obj->onu_traffic_rrd();
		if (!empty($error)) {
			return $error;
		}
	}


	if(isset($row['IP_ADDRESS'])) {
		if ($ip_address_state[$ip_address] == "up") {
			$status = "0";
			//GET STATUS via SNMP
			$status_base_oid = get_oid_cached("onu_status_oid", $row['PON_TYPE']);
			$status_oid = $status_base_oid . "." . $big_onu_id;
			$status = onu_status_from_walk($row['IP_ADDRESS'], $row['RO'], $row['PON_TYPE'], $status_base_oid, $big_onu_id);
			$debugTraffic = debug_onu_traffic_enabled($sn);
			if ($debugTraffic) {
				$statusKey = $ip_address . '|' . $pon_type;
				$statusIndexes = isset($onu_status_walks[$statusKey])
					? array_keys($onu_status_walks[$statusKey])
					: array();
				update_rrd_log('ONU status debug: ' . json_encode(array(
					'sn' => $sn,
					'olt' => $ip_address,
					'pon_type' => $pon_type,
					'configured_slot' => $row['SLOT_ID'],
					'configured_port' => $row['PORT_ID'],
					'configured_onu' => $row['PON_ONU_ID'],
					'expected_index' => $big_onu_id,
					'status_oid' => $status_oid,
					'walk_status' => $status === false ? null : (string) $status,
					'walk_indexes' => $statusIndexes,
				), JSON_UNESCAPED_SLASHES));
			}
			if ($status === false && empty($onu_poll_paused_hosts[$row['IP_ADDRESS']])) {
				$status = snmp_get_safe($row['IP_ADDRESS'], $row['RO'], $status_oid);
				if ($debugTraffic) {
					update_rrd_log('ONU status fallback debug: ' . json_encode(array(
						'sn' => $sn,
						'status_oid' => $status_oid,
						'fallback_status' => $status === false ? null : (string) $status,
					), JSON_UNESCAPED_SLASHES));
				}
			}
			$statusCode = in_array((string) $status, array('1', '2', '3'), true) ? (string) $status : 'unknown';
			$offlineReason = null;
			if ($statusCode === '2' || $statusCode === '3') {
				$reasonOid = get_oid_cached('onu_offline_reason_oid', $row['PON_TYPE']) . '.' . $big_onu_id;
				$reasonValue = snmp_get_multi_prefetched($row['IP_ADDRESS'], $row['RO'], array($reasonOid))[0] ?? false;
				$offlineReason = $reasonValue === false ? null : (string) $reasonValue;
			}
			$onuStatusCacheStmt->execute(array(
				':id' => $id,
				':status' => $statusCode,
				':reason' => $offlineReason,
			));
			if ($status == "1") {
				$trafficOids = array($traffic_in_oid, $traffic_out_oid);
				$trafficIndexAvailable = true;
				if ($row['PON_TYPE'] === 'GPON') {
					$trafficIndexAvailable = gpon_traffic_index_available(
						$row['IP_ADDRESS'],
						$row['RO'],
						get_oid_cached("gponRmtOnuDevTxOct", "GPON"),
						$traffic_id
					);
				}
				$pollTrafficOids = $row['PON_TYPE'] !== 'GPON' || $trafficIndexAvailable === true
					? $trafficOids
					: array();
				$totalInputTraffic = 'U';
				$totalOutputTraffic = 'U';
				$uniInputTraffic = 0;
				$uniOutputTraffic = 0;
				$uniTrafficComplete = (int) $row['PORTS'] > 0;

				$octets_in_ethernet = get_oid_cached("uni_octets_in_ethernet_oid", $row['PON_TYPE']) . ".";
				$octets_out_ethernet = get_oid_cached("uni_octets_out_ethernet_oid", $row['PON_TYPE']) . ".";
				//Onu Power
				$recv_power_oid = get_oid_cached("onu_recv_power_oid", $row['PON_TYPE']) . "." . $index_2;
				$send_power_oid = get_oid_cached("onu_send_power_oid", $row['PON_TYPE']) . "." . $index_2;
				//OLT RX Power
				$olt_rx_power_oid = get_oid_cached("olt_rx_power_oid", $row['PON_TYPE']) . "." . $big_onu_id;
				// RF Power
				$rf_input_power_oid = get_oid_cached("onu_rf_rx_power_oid", $row['PON_TYPE']) . "." . $catv_input_id;

				$powerOids = array($olt_rx_power_oid, $recv_power_oid);
				$distanceOidIndex = null;
				if ($pon_type === 'GPON' || $pon_type === 'XGSPON') {
					$distanceOidIndex = count($powerOids);
					$powerOids[] = get_oid_cached('onu_register_distance_oid', $pon_type) . '.' . $big_onu_id;
				} elseif ($pon_type === 'EPON') {
					$distanceOidIndex = count($powerOids);
					$powerOids[] = get_oid_cached('dot3MpcpRoundTripTime', 'OLT') . '.' . $big_onu_id;
				}
				$metricOids = array_merge($pollTrafficOids, $powerOids);
				$deviceTypeIndex = $row['PON_TYPE'] === 'XGSPON'
					? $snmp_obj->type3ponid($row['SLOT_ID'], $row['PORT_ID']) . '.' . $row['PON_ONU_ID']
					: $row['SLOT_ID'] * 10000000 + $row['PORT_ID'] * 100000 + $row['PON_ONU_ID'];
				$deviceTypeOidBase = get_oid_cached('onu_device_type_oid', $row['PON_TYPE']);
				$deviceTypeValue = onu_device_type_from_walk(
					$row['IP_ADDRESS'],
					$row['RO'],
					$row['PON_TYPE'],
					$deviceTypeOidBase,
					$deviceTypeIndex
				);
				$metricValues = snmp_get_multi_prefetched($row['IP_ADDRESS'], $row['RO'], $metricOids);
				$trafficValueCount = count($pollTrafficOids);
				$trafficValues = $trafficValueCount === 2
					? array_slice($metricValues, 0, 2)
					: array('U', 'U');
				$powerValues = array_slice($metricValues, $trafficValueCount);
				if (is_scalar($deviceTypeValue) && $deviceTypeValue !== false && $deviceTypeValue !== null) {
					$deviceType = preg_replace('/[\x00-\x1F\x7F]/', '', (string) $deviceTypeValue);
					$deviceType = trim(preg_replace('/^(?:STRING|OCTET STRING):\s*/i', '', $deviceType), " \t\n\r\0\x0B\"");
					if ($deviceType !== '' && strlen($deviceType) <= 100) {
						$onuDeviceTypeStmt->execute(array(
							':id' => $id,
							':device_type' => $deviceType,
							':current_device_type' => $deviceType,
						));
					}
				}
				$totalInputTraffic = is_scalar($trafficValues[0] ?? null)
					&& preg_match('/^\d+$/D', (string) $trafficValues[0])
					? (string) $trafficValues[0]
					: 'U';
				$totalOutputTraffic = is_scalar($trafficValues[1] ?? null)
					&& preg_match('/^\d+$/D', (string) $trafficValues[1])
					? (string) $trafficValues[1]
					: 'U';
				if (($totalInputTraffic === 'U' || $totalOutputTraffic === 'U') &&
					($row['PON_TYPE'] !== 'GPON' || $trafficIndexAvailable === true)) {
					update_rrd_log("Invalid ONU traffic counters for $ip_address oids=$traffic_in_oid,$traffic_out_oid");
				}
				$debugTraffic = debug_onu_traffic_enabled($sn);
				if ($debugTraffic) {
					$debugValues = array();
					foreach ($trafficOids as $trafficIndex => $trafficOid) {
						$value = $trafficValues[$trafficIndex] ?? null;
						$debugValues[$trafficOid] = array(
							'type' => gettype($value),
							'value' => is_scalar($value) ? (string) $value : null,
						);
					}
					update_rrd_log('ONU traffic debug: ' . json_encode(array(
						'sn' => $sn,
						'olt' => $ip_address,
						'pon_type' => $pon_type,
						'onu_index' => $big_onu_id,
						'values' => $debugValues,
					), JSON_UNESCAPED_SLASHES));
				}
				$oltRxRaw = isset($powerValues[0]) ? $powerValues[0] : false;
				$recvPowerRaw = isset($powerValues[1]) ? $powerValues[1] : false;
				$distance = null;
				$distanceValue = $distanceOidIndex !== null ? ($powerValues[$distanceOidIndex] ?? false) : false;
				if (is_numeric($distanceValue)) {
					$distance = $pon_type === 'EPON'
						? ((int) $distanceValue <= 46 ? 1 : (int) round(((float) $distanceValue - 46) * 1.6))
						: (int) $distanceValue;
				}
				if ($distance !== null) {
					$onuDistanceCacheStmt->execute(array(':id' => $id, ':distance' => $distance));
				}
				$rfPowerRaw = '0';
				$rfPowerReadAttempted = false;
				if ($rf == "Yes") {
					$rfAvailable = true;
					if ($row['PON_TYPE'] == "GPON") {
						if ($rfAvailable) {
							$rfAvailable = gpon_rf_source(
								$row['IP_ADDRESS'],
								$row['RO'],
								$catv_input_id
							);
							if (is_array($rfAvailable)) {
								$catv_input_id = $rfAvailable['index'];
								$rf_input_power_oid = $rfAvailable['power_oid'] . "." . $catv_input_id;
							}
						}
					} elseif ($row['PON_TYPE'] == "XGSPON") {
						if ($rfAvailable) {
							$rfStatusOid = get_oid_cached("onu_rf_status_oid", "XGSPON");
							$rfAvailable = xgspon_rf_index_available(
								$row['IP_ADDRESS'],
								$row['RO'],
								$rfStatusOid,
								$catv_input_id
							);
						}
					}
					if (is_string($rfAvailable)) {
						$catv_input_id = $rfAvailable;
						$rf_input_power_oid = get_oid_cached("onu_rf_rx_power_oid", "XGSPON") . "." . $catv_input_id;
					}
					if ($rfAvailable === false || $rfAvailable === null) {
						$rfPowerRaw = 'U';
						if ($debugTraffic) {
							$rfReason = $rfAvailable === null ? 'could not be discovered' : 'is unavailable';
							update_rrd_log("ONU CATV row $rfReason for $ip_address index=$catv_input_id; RF power not polled.");
						}
					} else {
						$rfPowerReadAttempted = true;
						$rfPowerRaw = snmp_get_rf_safe($row['IP_ADDRESS'], $row['RO'], $rf_input_power_oid);
					}
				}
				$olt_rx_power = is_numeric($oltRxRaw) ? round($oltRxRaw / 10, 4) : false;
				if (!is_numeric($oltRxRaw) || !is_numeric($recvPowerRaw)) {
					update_rrd_log("Invalid ONU optical power for $ip_address oids=$olt_rx_power_oid,$recv_power_oid");
				}
				if ($olt_rx_power !== false && $olt_rx_power > -30 && is_numeric($recvPowerRaw)) {
					$recv_power = $recvPowerRaw;
					if ($row['PON_TYPE'] == "GPON" || $row['PON_TYPE'] == "XGSPON" ) {
						if ($recv_power > 32767)
							$recv_power = $recv_power - 65535 - 1;
						$recv_power = round(($recv_power-15000)/500,2);
					}
					if ($row['PON_TYPE'] == "EPON") {
						$recv_power = round(10*log10($recv_power/10000),2);
					}


					if ($rf == "Yes") {
						$rf_input_power = is_numeric($rfPowerRaw) ? $rfPowerRaw : 'U';
						if ($rf_input_power === 'U' && $rfPowerReadAttempted) {
							update_rrd_log("Invalid ONU RF power for $ip_address oid=$rf_input_power_oid");
						}
						if ($rf_input_power !== 'U' && $row['PON_TYPE'] == "EPON")
							$rf_input_power = round($rf_input_power/10,4);
					} else {
						$rf_input_power = "0";
					}
					$ret = rrd_update($rrd_power, array("N:$recv_power:$olt_rx_power:$rf_input_power"));
					if( $ret == 0 )
					{
						$err = rrd_error();
						echo update_rrd_log_message("ERROR occurred: $err") . "\n";
					}

					// update arrays with recv_power
					if (array_key_exists($id, $rx_map)) {
							$update_list[] = [$id, $recv_power];
						} else {
							$insert_list[] = [$id, $recv_power];
						}

				}
				if ($hgu !== "Yes" || $row['PON_TYPE'] === "XGSPON") {
					if (!empty($onu_poll_paused_hosts[$ip_address])) {
						$deferredOnuRows[] = $row;
						continue;
					}
					$ethernetRrdFiles = array();
					$ethernetCounterOids = array();
					$ethernetIndexes = array();
					if ($row['PON_TYPE'] === "XGSPON") {
						$discoveredIndexes = xgspon_ethernet_indexes(
							$row['IP_ADDRESS'],
							$row['RO'],
							rtrim($octets_in_ethernet, '.'),
							$traffic_pon_index,
							$row['PON_ONU_ID']
						);
						if ($discoveredIndexes === null) {
							$uniTrafficComplete = false;
						} else {
							$ethernetIndexes = $discoveredIndexes;
							$uniTrafficComplete = $ethernetIndexes !== array();
							if (!$uniTrafficComplete) {
								update_rrd_log("ONU Ethernet rows unavailable for $ip_address index=$traffic_pon_index." .
									$row['PON_ONU_ID'] . "; aggregate traffic fallback not available.");
							}
						}
					} else {
						for ($i = 1; $i <= (int) $row['PORTS']; $i++) {
							$ethernetIndexes[] = $i;
						}
					}
					foreach ($ethernetIndexes as $ethernetIndex) {
						$ethernetIndex = (string) $ethernetIndex;
						$dot = strrpos($ethernetIndex, '.');
						$i = (int) ($dot === false ? $ethernetIndex : substr($ethernetIndex, $dot + 1));
						$ethernet_id = $row['SLOT_ID'] * 10000000 + $row['PORT_ID'] * 100000 + $row['PON_ONU_ID'] * 1000 + $i;
						if ($row['PON_TYPE'] == "GPON")
							$ethernet_id = $index_2 + $i - 1;
						if ($row['PON_TYPE'] == "XGSPON")
							$ethernet_id = $ethernetIndex;
						$octets_ethernet = dirname(__FILE__) . "/rrd/" . $sn . "_" . $i . ".rrd";
						if(!is_file($octets_ethernet)) {
							$opts = array( "--step", "300", "--start", "0",
							   "DS:input:DERIVE:1800:0:U",
							   "DS:output:DERIVE:1800:0:U",
							   "RRA:AVERAGE:0.5:1:600",
							   "RRA:AVERAGE:0.5:6:700",
							   "RRA:AVERAGE:0.5:24:775",
							   "RRA:AVERAGE:0.5:288:797",
							   "RRA:MAX:0.5:1:600",
							   "RRA:MAX:0.5:6:700",
							   "RRA:MAX:0.5:24:775",
							   "RRA:MAX:0.5:288:797"
							);
							$ret = rrd_create($octets_ethernet, $opts);

							if( $ret == 0 )
							{
								$err = rrd_error();
								return $err;
							}
						}


						$ethernetRrdFiles[] = $octets_ethernet;
						$ethernetCounterOids[] = $octets_in_ethernet . $ethernet_id;
						$ethernetCounterOids[] = $octets_out_ethernet . $ethernet_id;
					}
					foreach (array_chunk($ethernetCounterOids, 16) as $chunkIndex => $oidChunk) {
						$counterValues = snmp_get_multi_prefetched($row['IP_ADDRESS'], $row['RO'], $oidChunk);
						$firstPort = $chunkIndex * 8;
						$portCount = (int) ceil(count($oidChunk) / 2);
						for ($portOffset = 0; $portOffset < $portCount; $portOffset++) {
							$counterIndex = $portOffset * 2;
							$in = $counterValues[$counterIndex] ?? false;
							$out = $counterValues[$counterIndex + 1] ?? false;
							$in = is_scalar($in) && preg_match('/^\d+$/D', (string) $in) ? $in : 'U';
							$out = is_scalar($out) && preg_match('/^\d+$/D', (string) $out) ? $out : 'U';
							if ($in === 'U' || $out === 'U') {
								$uniTrafficComplete = false;
								update_rrd_log("Invalid ONU Ethernet counters for $ip_address oids=" . $oidChunk[$counterIndex] . ',' . $oidChunk[$counterIndex + 1]);
							} else {
								$uniInputTraffic += (int) $in;
								$uniOutputTraffic += (int) $out;
							}
							$rrdIndex = $firstPort + $portOffset;
							$ret = rrd_update($ethernetRrdFiles[$rrdIndex], array("N:$in:$out"));
							if ($ret == 0) {
								update_rrd_log('ONU Ethernet RRD update failed: ' . rrd_error());
							}
						}
					}
				}
				$trafficSource = $row['PON_TYPE'] === 'EPON' ? 'if-mib' : 'per-onu';
				$usingUniFallback = $uniTrafficComplete &&
					(($totalInputTraffic === '0' && $totalOutputTraffic === '0' &&
						($uniInputTraffic !== 0 || $uniOutputTraffic !== 0)) ||
						$totalInputTraffic === 'U' || $totalOutputTraffic === 'U');
				if ($usingUniFallback) {
					$totalInputTraffic = (string) $uniInputTraffic;
					$totalOutputTraffic = (string) $uniOutputTraffic;
					$trafficSource = 'uni-sum-fallback';
					if ($debugTraffic) {
						update_rrd_log("Using ONU UNI counters for $ip_address because device counters are zero or unavailable.");
					}
				}
				$ret = rrd_update($rrd_traffic, array("N:$totalInputTraffic:$totalOutputTraffic"));
				if ($debugTraffic) {
					update_rrd_log('ONU traffic RRD debug: ' . json_encode(array(
						'sn' => $sn,
						'rrd' => basename($rrd_traffic),
						'source' => $trafficSource,
						'aggregate' => array($trafficValues[0] ?? null, $trafficValues[1] ?? null),
						'uni_sum' => array($uniInputTraffic, $uniOutputTraffic),
						'uni_complete' => $uniTrafficComplete,
						'update' => "N:$totalInputTraffic:$totalOutputTraffic",
						'success' => (bool) $ret,
						'rrd_last' => function_exists('rrd_last') ? @rrd_last($rrd_traffic) : null,
					), JSON_UNESCAPED_SLASHES));
				}
				if ($ret == 0) {
					update_rrd_log('ONU traffic RRD update failed: ' . rrd_error());
				}
			}
		}
	}
	// Breaker tripped while polling this ONU: some of its reads were skipped.
	if (!empty($onu_poll_paused_hosts[$row['IP_ADDRESS']])) {
		$deferredOnuRows[] = $row;
	}
	if ($onu_poll_delay_ms > 0) {
		usleep($onu_poll_delay_ms * 1000);
	}
}
if ($onuPass === 1 && $deferredOnuRows && empty($onu_poll_paused_hosts)) {
	$elapsed = microtime(true) - $pollStartedAt;
	if ($elapsed + $onu_retry_delay_seconds >= $onu_retry_budget_seconds) {
		update_rrd_log(sprintf('Not retrying %d ONU(s) on paused OLTs: %.0f seconds elapsed, retry budget is %d seconds.', count($deferredOnuRows), $elapsed, $onu_retry_budget_seconds));
		break;
	}
	$deferredCount = count($deferredOnuRows);
	$retryRows = $deferredOnuRows;
	if ($onu_retry_row_limit > 0 && $deferredCount > $onu_retry_row_limit) {
		$retryRows = array_slice($deferredOnuRows, 0, $onu_retry_row_limit);
		update_rrd_log(sprintf(
			'Retrying %d of %d deferred ONU(s); leaving the remainder for the next poll.',
			count($retryRows),
			$deferredCount
		));
	} else {
		update_rrd_log(sprintf('Retrying %d ONU(s) on paused OLTs after %d seconds.', $deferredCount, $onu_retry_delay_seconds));
	}
	if ($onu_retry_delay_seconds > 0) {
		sleep($onu_retry_delay_seconds);
	}
	$snmp_timeout_counts = array();
	$onu_poll_paused_hosts = array();
	$onu_status_walks = array();
	$retryHosts = array();
	foreach ($retryRows as $retryRow) {
		$retryHosts[(string) $retryRow['IP_ADDRESS']] = true;
	}
	foreach (array_keys($snmp_prefetch_values) as $prefetchKey) {
		if (strpos($prefetchKey, '|') !== false) {
			list($prefetchHost) = explode('|', $prefetchKey, 2);
			if (isset($retryHosts[$prefetchHost])) {
				unset($snmp_prefetch_values[$prefetchKey]);
			}
		}
	}
	$pendingOnuRows = $retryRows;
} else {
	break;
}
}
// Update exisiting recv_power values

$db->beginTransaction();

$stmt = $db->prepare("
    UPDATE ONU_RX_POWER 
    SET RX_POWER = ? 
    WHERE CUSTOMERS_ID = ?
");

foreach ($update_list as $u) {
    $stmt->execute([$u[1], $u[0]]);
}

$db->commit();
// Update new recv_power values
$db->beginTransaction();

$stmt = $db->prepare("
    INSERT INTO ONU_RX_POWER (CUSTOMERS_ID, RX_POWER)
    VALUES (?, ?)
");

foreach ($insert_list as $i) {
    $stmt->execute([$i[0], $i[1]]);
}

$db->commit();

if ($pollWorkerIp !== null) {
	exit(0);
}

// UPDATE OLT GRAPHS

$updatedTrafficRrds = array();
try {
	$result = $db->query("SELECT OLT.ID, OLT.NAME as OLT_NAME, MODEL, INET_NTOA(OLT.IP_ADDRESS) as IP_ADDRESS, OLT.RO as RO, OLT.RW as RW, OLT_MODEL.TYPE as TYPE from OLT LEFT JOIN OLT_MODEL on OLT.MODEL=OLT_MODEL.ID");
} catch (PDOException $e) {
	echo update_rrd_log_message("Connection Failed:" . $e->getMessage()) . "\n";
	exit;
}
$oltMetricsCacheStmt = $db->prepare('UPDATE OLT_STATUS_CACHE SET TEMPERATURE = :temperature, CPU_LOAD = :cpu, UPTIME_TICKS = :uptime, POLLED_AT = NOW() WHERE OLT_ID = :id');

while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
	$ip_address = $row['IP_ADDRESS'];
	$olt_name = $row['OLT_NAME'];
	$ro = $row['RO'];
	$rw = $row['RW'];
	$olt_type = $row['TYPE'];


	if ($ip_address_state[$ip_address] == "up") {
		if ($olt_type == "XGSPON") {
			$temperatureData = xgspon_temperature_readings($row['IP_ADDRESS'], $row['RO']);
			$olt_temp = null;
			if (is_array($temperatureData)) {
				list($sensors, $readings) = $temperatureData;
				$environmentIndices = xgspon_environment_indices($sensors);
				if (count($environmentIndices) === 1) {
					$olt_temp = $readings[$environmentIndices[0]];
				} else {
					update_rrd_log("Expected one XGS-PON Environment temperature sensor for $ip_address; found " . count($environmentIndices));
				}
				foreach ($readings as $index => $reading) {
					$sensorRrd = __DIR__ . "/rrd/" . xgspon_temperature_rrd_name($ip_address, $index);
					update_temperature_rrd($sensorRrd, $reading, true);
				}
			}
			$olt_cpu_oid = get_oid_cached("olt_cpu_oid", "XGSPON_OLT");
		}else{
			$olt_temp = snmp_get_safe($row['IP_ADDRESS'], $row['RO'], get_oid_cached("olt_temp_oid", "OLT"));
			$olt_cpu_oid = get_oid_cached("olt_cpu_oid", "OLT");
		}
		$rrd_name_temp = dirname(__FILE__) . "/rrd/" . $ip_address . "_temp.rrd";
		$rrd_name_cpu = dirname(__FILE__) . "/rrd/" . $ip_address . "_cpu.rrd";
		$temperatureCache = is_numeric($olt_temp) && is_finite((float) $olt_temp) ? (float) $olt_temp : null;
		if ($temperatureCache === null) {
			update_rrd_log("Invalid or unavailable OLT temperature for $ip_address");
		}
		update_temperature_rrd($rrd_name_temp, $temperatureCache === null ? null : $olt_temp, $olt_type == "XGSPON");

		$opts = array( "--step", "300", "--start", "0");

		// NOTE: original code switched valueretrieval globally to
		// SNMP_VALUE_LIBRARY for this walk (to get typed values with
		// units, e.g. "50" vs "50 percent"). Since sessions are now
		// created fresh per call, this is set directly on the session
		// object instead of via the removed global snmp_set_* calls.
		$cpu_session = new SNMP(SNMP::VERSION_2C, $row['IP_ADDRESS'], $row['RO'], 2000000, 2);
		$cpu_session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
		$cpu_session->quick_print = true;
		$cpu_session->enum_print = true;
		$cpu_session->valueretrieval = SNMP_VALUE_LIBRARY;
		$cpus = @$cpu_session->walk($olt_cpu_oid);

		if (!is_array($cpus)) {
			update_rrd_log("SNMP CPU walk failed for {$row['IP_ADDRESS']}");
			$cpus = [];
		}

		$cpuRrdValues = array();
		$cpuLoadValues = array();
		foreach ($cpus as $cpu_oid => $cpu) {
			$cpuOid = ltrim((string) $cpu_oid, '.');
			$suffix = strpos($cpuOid, ltrim($olt_cpu_oid, '.') . '.') === 0
				? substr($cpuOid, strlen(ltrim($olt_cpu_oid, '.')) + 1)
				: (string) $cpuOid;
			$indexParts = explode('.', $suffix);
			array_pop($indexParts);
			$slot = preg_replace('/[^A-Za-z0-9_]/', '', implode('', $indexParts));
			if ($slot === '') {
				$slot = '0';
			}
			array_push($opts, "DS:cpu$slot:GAUGE:1800:0:100");
			$cpuLoad = (float) $cpu;
			if (abs($cpuLoad) > 100) {
				$cpuLoad = $cpuLoad / 100;
			}
			$cpuLoadValues[] = $cpuLoad;
			$cpuRrdValues[] = round($cpuLoad, 2);
		}
		$cpuCache = count($cpuLoadValues) > 0 ? array_sum($cpuLoadValues) / count($cpuLoadValues) : null;
		$uptimeType = $olt_type == "XGSPON" ? "XGSPON_OLT" : "OLT";
		$uptimeCache = snmp_get_safe($ip_address, $ro, get_oid_cached("sys_uptime_oid", $uptimeType));
		$uptimeCache = is_numeric($uptimeCache) ? (int) $uptimeCache : null;
		$oltMetricsCacheStmt->execute(array(
			':temperature' => $temperatureCache,
			':cpu' => $cpuCache,
			':uptime' => $uptimeCache,
			':id' => $row['ID'],
		));

		array_push($opts,
			   "RRA:AVERAGE:0.5:1:600",
			   "RRA:AVERAGE:0.5:6:700",
			   "RRA:AVERAGE:0.5:24:775",
			   "RRA:AVERAGE:0.5:288:797",
			   "RRA:MAX:0.5:1:600",
			   "RRA:MAX:0.5:6:700",
			   "RRA:MAX:0.5:24:775",
			   "RRA:MAX:0.5:288:797"
		);
		if(!is_file($rrd_name_cpu)){
			$ret = rrd_create($rrd_name_cpu, $opts);
			if( $ret == 0 )
			{
				$err = rrd_error();
				return $err;
			}
		}
		if ($cpuRrdValues) {
			$ret = rrd_update($rrd_name_cpu, array('N:' . implode(':', $cpuRrdValues)));
			if( $ret == 0 )
			{
				$err = rrd_error();
				echo update_rrd_log_message("ERROR occurred: $err") . "\n";
			}
		}

		$ethernetIndexOid = get_oid_cached('dot3StatsIndex', 'OLT');
		$ethernetIndexes = snmp_walk_safe(
			$row['IP_ADDRESS'],
			$row['RO'],
			$ethernetIndexOid,
			false,
			false,
			'olt-ethernet-index'
		);
		if (is_array($ethernetIndexes)) {
			$interfaceIndexes = array_values(array_unique(array_filter(array_map(
				function ($index) {
					return is_numeric($index) ? (string) (int) $index : null;
				},
				$ethernetIndexes
			))));
			foreach ($interfaceIndexes as $interfaceIndex) {
				$trafficRrd = __DIR__ . "/rrd/" . $ip_address . "_" . $interfaceIndex . "_traffic.rrd";
				if (!is_file($trafficRrd)) {
					$trafficOptions = array(
						'--step', '300', '--start', '0',
						'DS:input:DERIVE:1800:0:U',
						'DS:output:DERIVE:1800:0:U',
						'RRA:AVERAGE:0.5:1:600',
						'RRA:AVERAGE:0.5:6:700',
						'RRA:AVERAGE:0.5:24:775',
						'RRA:AVERAGE:0.5:288:797',
						'RRA:MAX:0.5:1:600',
						'RRA:MAX:0.5:6:700',
						'RRA:MAX:0.5:24:775',
						'RRA:MAX:0.5:288:797',
					);
					if (!rrd_create($trafficRrd, $trafficOptions)) {
						update_rrd_log('OLT traffic RRD creation failed: ' . rrd_error());
						continue;
					}
				}
				$counterOids = array(
					get_oid_cached('ifHCInOctets', 'OLT') . '.' . $interfaceIndex,
					get_oid_cached('ifHCOutOctets', 'OLT') . '.' . $interfaceIndex,
				);
				$counterValues = snmp_get_multi_safe(
					$row['IP_ADDRESS'],
					$row['RO'],
					$counterOids,
					false
				);
				$in = $counterValues[0] ?? null;
				$out = $counterValues[1] ?? null;
				if (!is_scalar($in) || !is_scalar($out) ||
					!preg_match('/^\d+$/D', (string) $in) ||
					!preg_match('/^\d+$/D', (string) $out)) {
					update_rrd_log(
						"Invalid OLT Ethernet counters for $ip_address index=$interfaceIndex"
					);
					continue;
				}
				if (rrd_update($trafficRrd, array("N:$in:$out"))) {
					$updatedTrafficRrds[$trafficRrd] = true;
				} else {
					update_rrd_log("RRD update error for $trafficRrd: " . rrd_error());
				}
			}
		}
	}
}
// UPDATE PON PORTS GRAPHS


try {
	$result = $db->query("SELECT PON.ID, PON.SLOT_ID, PON.PORT_ID, INET_NTOA(OLT.IP_ADDRESS) as IP_ADDRESS, CARDS_MODEL.PON_TYPE, OLT.RO from PON LEFT JOIN OLT on PON.OLT=OLT.ID LEFT JOIN CARDS_MODEL on PON.CARDS_MODEL_ID=CARDS_MODEL.ID");
} catch (PDOException $e) {
	echo update_rrd_log_message("Connection Failed:" . $e->getMessage()) . "\n";
	exit;
}


while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
	$ip_address = $row['IP_ADDRESS'];
	if ($ip_address_state[$ip_address] == "up") {
		if ($row['PON_TYPE'] == "XGSPON") {
			$port = $pon_obj->type3ponid($row['SLOT_ID'],$row['PORT_ID']);
		}else{
			$port = $pon_obj->type2ponid($row['SLOT_ID'],$row['PORT_ID']);
		}
		$rrd_name = dirname(__FILE__) . "/rrd/" . $ip_address . "_" . $port . "_traffic.rrd";
		$rrd_unicast = dirname(__FILE__) . "/rrd/" . $ip_address . "_" . $port . "_unicast.rrd";
		$rrd_broadcast = dirname(__FILE__) . "/rrd/" . $ip_address . "_" . $port . "_broadcast.rrd";
		$rrd_multicast = dirname(__FILE__) . "/rrd/" . $ip_address . "_" . $port . "_multicast.rrd";
		$ifHCInOctets = get_oid_cached("ifHCInOctets", "OLT") . "." . $port;
		$ifHCOutOctets = get_oid_cached("ifHCOutOctets", "OLT") . "." . $port;
		//Unicast
		$ifHCInUcastPkts = get_oid_cached("ifHCInUcastPkts", "OLT") . "." . $port;
		$ifHCOutUcastPkts = get_oid_cached("ifHCOutUcastPkts", "OLT") . "." . $port;
		//Broadcast
		$ifHCInBroadcastPkts = get_oid_cached("ifHCInBroadcastPkts", "OLT") . "." . $port;
		$ifHCOutBroadcastPkts = get_oid_cached("ifHCOutBroadcastPkts", "OLT") . "." . $port;
		//Multicast
		$ifHCInMulticastPkts = get_oid_cached("ifHCInMulticastPkts", "OLT") . "." . $port;
		$ifHCOutMulticastPkts = get_oid_cached("ifHCOutMulticastPkts", "OLT") . "." . $port;
		$opts = array("--step", "300", "--start", "0",
		"DS:input:DERIVE:1800:0:U",
		"DS:output:DERIVE:1800:0:U",
		"RRA:AVERAGE:0.5:1:600",
		"RRA:AVERAGE:0.5:6:700",
		"RRA:AVERAGE:0.5:24:775",
		"RRA:AVERAGE:0.5:288:797",
		"RRA:MAX:0.5:1:600",
		"RRA:MAX:0.5:6:700",
		"RRA:MAX:0.5:24:775",
		"RRA:MAX:0.5:288:797"
		);

		$opts_packets = array("--step", "300", "--start", "0",
		"DS:input:DERIVE:1800:0:U",
		"DS:output:DERIVE:1800:0:U",
		"RRA:AVERAGE:0.5:1:600",
		"RRA:AVERAGE:0.5:6:700",
		"RRA:AVERAGE:0.5:24:775",
		"RRA:AVERAGE:0.5:288:797",
		"RRA:MAX:0.5:1:600",
		"RRA:MAX:0.5:6:700",
		"RRA:MAX:0.5:24:775",
		"RRA:MAX:0.5:288:797"
		);
		if(!is_file($rrd_name)){
			$ret = rrd_create($rrd_name, $opts);
			if( $ret == 0 ){
				$err = rrd_error();
				return $err;
			}
		}
		if(!is_file($rrd_unicast)){
			$ret = rrd_create($rrd_unicast, $opts_packets);
			if( $ret == 0 ){
				$err = rrd_error();
				return $err;
			}
		}
		if(!is_file($rrd_broadcast)){
			$ret = rrd_create($rrd_broadcast, $opts_packets);
			if( $ret == 0 ){
				$err = rrd_error();
				return $err;
			}
		}
		if(!is_file($rrd_multicast)){
			$ret = rrd_create($rrd_multicast, $opts_packets);
			if( $ret == 0 ){
				$err = rrd_error();
				return $err;
			}
		}
		$ponCounterOids = array(
			$ifHCInOctets, $ifHCOutOctets,
			$ifHCInUcastPkts, $ifHCOutUcastPkts,
			$ifHCInBroadcastPkts, $ifHCOutBroadcastPkts,
			$ifHCInMulticastPkts, $ifHCOutMulticastPkts,
		);
		$ponCounterValues = snmp_get_multi_safe($row['IP_ADDRESS'], $row['RO'], $ponCounterOids, false);
		$ponRrds = array($rrd_name, $rrd_unicast, $rrd_broadcast, $rrd_multicast);
		foreach ($ponRrds as $counterIndex => $rrdFile) {
			if ($counterIndex === 0 && isset($updatedTrafficRrds[$rrdFile])) {
				continue;
			}
			$in = $ponCounterValues[$counterIndex * 2] ?? null;
			$out = $ponCounterValues[$counterIndex * 2 + 1] ?? null;
			if (!is_scalar($in) || !is_scalar($out) ||
				!preg_match('/^\d+$/D', (string) $in) || !preg_match('/^\d+$/D', (string) $out)) {
				$pair = snmp_get_multi_safe($row['IP_ADDRESS'], $row['RO'], array_slice($ponCounterOids, $counterIndex * 2, 2));
				$in = $pair[0] ?? null;
				$out = $pair[1] ?? null;
			}
			if (!is_scalar($in) || !is_scalar($out) ||
				!preg_match('/^\d+$/D', (string) $in) || !preg_match('/^\d+$/D', (string) $out)) {
				update_rrd_log("Invalid PON counters for $ip_address index=$port rrd=$rrdFile");
				continue;
			}
			if (!rrd_update($rrdFile, array("N:$in:$out"))) {
				update_rrd_log("RRD update error for $rrdFile: " . rrd_error());
			} elseif ($counterIndex === 0) {
				$updatedTrafficRrds[$rrdFile] = true;
			}
		}
	}
}


?>