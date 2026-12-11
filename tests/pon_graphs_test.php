<?php
// Run with: php tests/pon_graphs_test.php
if (isset($argv[1])) {
    $scenario = $argv[1];
    $retryFailures = 0;
    putenv('RASEPON_ONU_RETRY_DELAY=0');
    putenv('RASEPON_POLL_PARALLEL=0');    if (in_array($scenario, array('poll-output-error', 'poll-onu-counters-fail'), true)) {
        date_default_timezone_set('Asia/Kathmandu');
    }
    $isOnu = strpos($scenario, 'poll-onu-') === 0;
    $portType = in_array($scenario, array('poll-epon', 'poll-onu-epon'), true) ? 'EPON' :
        (($isOnu && !in_array($scenario, array('poll-onu-xgs', 'poll-onu-xgs-rf-missing', 'poll-onu-xgs-hgu'), true)) ||
        in_array($scenario, array('poll-gpon', 'detail-gpon', 'view-gpon'), true) ? 'GPON' : 'XGSPON');
    $index = $portType === 'XGSPON' ? '2686484481' : '65';
    $testPonIndex = $index;
    $rrdUpdates = array();
    $rrdCreates = array();
    $rrdTunes = array();
    $rrdGraphs = array();
    $rrdGraphCalls = array();
    $snmpRequests = array();
    $metricUpdates = array();
    $deviceTypeUpdates = array();

    define('SNMP_VALUE_PLAIN', 0);
    define('SNMP_VALUE_LIBRARY', 1);
    define('SNMP_OID_OUTPUT_NUMERIC', 0);
    function snmp_set_oid_output_format($value) {}
    function snmp_set_quick_print($value) {}
    function snmp_set_enum_print($value) {}
    function snmp_set_valueretrieval($value) {}
    function rrd_create($file, $opts) {
        global $rrdCreates;
        $rrdCreates[basename($file)] = $opts;
        return true;
    }
    function rrd_info($file) {
        global $scenario;
        if (basename($file) === '192.0.2.1_cpu.rrd') {
            return array(
                'ds[cpu1].type' => 'GAUGE',
                'ds[cpu2].type' => 'GAUGE',
            );
        }
        if ($scenario === 'poll-temp-info-failure') { return false; }
        if ($scenario === 'view-temp-missing-rrd' && strpos($file, '_temp_1115848707.rrd') !== false) { return false; }
        if ($scenario === 'view-temp-legacy-missing' && basename($file) === '192.0.2.1_temp.rrd') { return false; }
        if ($scenario === 'poll-temp-unbounded') {
            return array('ds[temp].min' => NAN, 'ds[temp].max' => NAN);
        }
        return array('ds[temp].min' => 0.0, 'ds[temp].max' => 100.0);
    }
    function rrd_tune($file, $opts) {
        global $rrdTunes, $scenario;
        $rrdTunes[] = array($file, $opts);
        return $scenario !== 'poll-temp-tune-failure';
    }
    function rrd_update($file, $values) {
        global $rrdUpdates, $scenario;
        $rrdUpdates[basename($file)][] = $values[0];
        if ($scenario === 'poll-output-error' && basename($file) === '192.0.2.1_cpu.rrd') {
            return false;
        }
        return true;
    }
    function rrd_graph($file, $opts) {
        global $rrdGraphs, $rrdGraphCalls, $scenario;
        $rrdGraphs[basename($file)] = $opts;
        $rrdGraphCalls[] = basename($file);
        if ($scenario === 'view-error' && strpos($file, '_2686484481_traffic.gif') !== false) {
            return false;
        }
        if ($scenario === 'view-temp-error' && strpos($file, '_temp.gif') !== false) {
            return false;
        }
        return array(500, 140);
    }
    function rrd_error() { return 'mock RRD error'; }

    class SNMP {
        const VERSION_1 = 1;
        const VERSION_2C = 2;
        public $valueretrieval, $oid_output_format, $quick_print, $enum_print;
        private $error = '';
        public function __construct(...$args) {}
        public function getError() { return $this->error; }
        public function get($oids) {
            global $index, $scenario, $snmpRequests, $isOnu;
            $snmpRequests[] = $oids;
            if (!is_array($oids)) {
                if ($isOnu && (strpos($oids, '1.3.6.1.4.1.8886.18.3.1.3.1.1.17.') === 0 ||
                    strpos($oids, '1.3.6.1.4.1.8886.18.2.1.3.1.1.8.') === 0 ||
                    strpos($oids, '1.3.6.1.4.1.8886.2.3233.3.3.2.1.17.') === 0)) {
                    if ($scenario === 'poll-onu-status-fail') {
                        $this->error = 'Mock timeout';
                        return false;
                    }
                    return '1';
                }
                if ($scenario === 'view-status-failure' && $oids === '1.3.6.1.4.1.8886.2.1.1.21.0') {
                    return false;
                }
                if ($scenario === 'poll-onu-gpon-rf-unsupported' &&
                    (strpos($oids, '1.3.6.1.4.1.8886.18.3.6.10.1.1.2.') === 0 ||
                     strpos($oids, '1.3.6.1.4.1.8886.2.3233.3.6.7.2.1.2.') === 0)) {
                    return false;
                }
                if ($scenario === 'poll-onu-gpon-rf-status-missing' &&
                    (strpos($oids, '1.3.6.1.4.1.8886.18.3.6.10.1.1.2.') === 0 ||
                     strpos($oids, '1.3.6.1.4.1.8886.2.3233.3.6.7.2.1.2.') === 0)) {
                    return false;
                }
                if (strpos($oids, '1.3.6.1.4.1.8886.18.3.6.10.1.1.2.') === 0 ||
                    strpos($oids, '1.3.6.1.4.1.8886.2.3233.3.6.7.2.1.2.') === 0) {
                    return '1';
                }
                if (in_array($scenario, array('poll-onu-rf-missing', 'poll-onu-xgs-rf-missing'), true) &&
                    (strpos($oids, '1.3.6.1.4.1.8886.2.3233.3.12.7.2.1.10.') === 0 ||
                     strpos($oids, '1.3.6.1.4.1.8886.18.3.6.10.1.1.8.') === 0)) {
                    return false;
                }
                if ($oids === '1.3.6.1.4.1.8886.2.11.15.2.1.3.1115848705') {
                    if ($scenario === 'poll-temp-read-failure') { return false; }
                    if ($scenario === 'poll-temp-invalid') { return 'No Such Instance'; }
                    return $scenario === 'poll-temp-negative' ? '-5' : '42';
                }
                if ($oids === '1.3.6.1.4.1.8886.2.11.15.2.1.3.1115848706') { return '42'; }
                if ($oids === '1.3.6.1.4.1.8886.2.11.15.2.1.3.1115848707') {
                    return $scenario === 'poll-temp-partial' ? false : '58';
                }
                if (strpos($oids, '1.3.6.1.2.1.2.2.1.2.') === 0) {
                    if ($scenario === 'view-description-failure') { return false; }
                    return strpos($oids, $index) !== false ? 'gpon-olt-1/0/1' : 'uplink';
                }
                return '100';
            }
            if ($isOnu && (strpos($oids[0], '1.3.6.1.4.1.8886.18.3.1.3.3.1.1.') === 0 ||
                strpos($oids[0], '1.3.6.1.2.1.155.1.4.1.5.1.2.') === 0 ||
                strpos($oids[0], '1.3.6.1.4.1.8886.2.3233.3.3.4.1.1.') === 0)) {
                if (in_array($scenario, array('poll-onu-power-fail', 'poll-onu-timeout-circuit'), true) ||
                    ($scenario === 'poll-onu-timeout-retry' && ++$GLOBALS['retryFailures'] <= 3)) {
                    $this->error = 'Mock timeout';
                    if ($scenario !== 'poll-onu-power-fail') { $this->error = 'No response from 192.0.2.1'; }
                    return false;
                }
                $result = array('.' . $oids[1] => '15000', '.' . $oids[0] => '-200');
                if (isset($oids[2])) {
                    $result['.' . $oids[2]] = $scenario === 'poll-onu-rf-missing' ? '2500' : '55';
                }
                foreach (array_slice($oids, 3) as $oid) {
                    if (strpos($oid, '8886.18.3.6.1.1.1.10.') !== false ||
                        strpos($oid, '8886.2.3233.3.12.1.2.1.11.') !== false ||
                        strpos($oid, '8886.18.2.6.1.1.1.12.') !== false) {
                        $result['.' . $oid] = 'RAISECOM ONU';
                    }
                }
                return $result;
            }
            if ($isOnu && (strpos($oids[0], '1.3.6.1.4.1.8886.18.3.6.10.1.1.2.') === 0 ||
                strpos($oids[0], '1.3.6.1.4.1.8886.2.3233.3.6.7.2.1.2.') === 0)) {
                $result = array();
                foreach ($oids as $oid) {
                    $result['.' . $oid] = $scenario === 'poll-onu-gpon-rf-status-missing' ? false : '1';
                }
                return $result;
            }
            if ($isOnu && ((count($oids) !== 8 &&
                strpos($oids[0], '1.3.6.1.2.1.31.1.1.1.6.') === 0) ||
                strpos($oids[0], '1.3.6.1.4.1.8886.2.3233.3.6.1.4.1.7.') === 0 ||
                strpos($oids[0], '1.3.6.1.4.1.8886.2.3233.3.12.1.4.1.7.') === 0)) {
                if (in_array($scenario, array('poll-onu-counters-fail', 'poll-onu-power-fail', 'poll-onu-timeout-circuit'), true)) {
                    $this->error = $scenario === 'poll-onu-timeout-circuit' ? 'No response from 192.0.2.1' : 'Mock timeout';
                    return false;
                }
                $isIfMib = strpos($oids[0], '1.3.6.1.2.1.31.1.1.1.6.') === 0;
                $value = strpos($oids[0], '1.3.6.1.4.1.8886.2.3233.3.12.1.4.1.7.') === 0 ? '0' :
                    ($isIfMib ? '0' : '123');
                $result = array('.' . $oids[0] => $value, '.' . $oids[1] =>
                    $isIfMib ? '17637031' : ($value === '0' ? '0' : '456'));
                foreach (array_slice($oids, 2) as $oid) {
                    if (strpos($oid, '8886.18.3.6.1.1.1.10.') !== false ||
                        strpos($oid, '8886.2.3233.3.12.1.2.1.11.') !== false ||
                        strpos($oid, '8886.18.2.6.1.1.1.12.') !== false) {
                        $result['.' . $oid] = 'RAISECOM ONU';
                    } elseif (strpos($oid, '.1.3.1.1.16.') !== false ||
                        strpos($oid, '.10.7.2.1.1.') !== false) {
                        $result['.' . $oid] = '55';
                    } elseif (strpos($oid, '8886.18.3.6.3.1.1.16.') !== false ||
                        strpos($oid, '8886.2.3233.3.6.2.2.1.16.') !== false ||
                        strpos($oid, '8886.18.2.8.1.2.1.2.5.') !== false) {
                        $result['.' . $oid] = '15000';
                    } elseif (strpos($oid, '8886.18.3.6.5.2.1.2.') !== false ||
                        strpos($oid, '8886.2.3233.3.12.3.3.1.2.') !== false) {
                        $result['.' . $oid] = '123';
                    } elseif (strpos($oid, '8886.18.3.6.5.2.1.15.') !== false ||
                        strpos($oid, '8886.2.3233.3.12.3.3.1.15.') !== false) {
                        $result['.' . $oid] = '456';
                    } else {
                        $result['.' . $oid] = '-200';
                    }
                }
                return $result;
            }
            if ($isOnu && (strpos($oids[0], '1.3.6.1.4.1.8886.2.3233.3.12.3.3.1.2.') === 0 ||
                strpos($oids[0], '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.') === 0 ||
                strpos($oids[0], '1.3.6.1.4.1.8886.18.2.6.3.3.1.6.') === 0)) {
                if (in_array($scenario, array('poll-onu-counters-fail', 'poll-onu-timeout-circuit'), true) ||
                    ($scenario === 'poll-onu-timeout-retry' && ++$GLOBALS['retryFailures'] <= 3)) {
                    $this->error = $scenario === 'poll-onu-counters-fail' ?
                        'Mock timeout' : 'No response from 192.0.2.1';
                    return false;
                }
                if ($scenario === 'poll-onu-partial') {
                    return array('.' . $oids[3] => '888', '.' . $oids[0] => '123',
                        '.1.3.6.1.4.1.9999.1' => '999', '.' . $oids[2] => '777');
                }
                return array('.' . $oids[1] => '456', '.' . $oids[0] => '123');
            }
            $values = array('6' => '0', '10' => '17637031', '7' => '0', '11' => '115',
                '9' => '0', '13' => '73949', '8' => '0', '12' => '47404');
            $result = array();
            foreach ($oids as $oid) {
                $parts = explode('.', $oid);
                $counter = $parts[count($parts) - 2];
                $result[$oid] = $scenario === 'poll-invalid' && $counter === '11'
                    ? 'No Such Instance' : $values[$counter];
            }
            if (in_array($scenario, array('poll-short', 'poll-short-walk'), true) && count($oids) === 8) {
                array_pop($result);
            }
            return $result;
        }
        public function walk($oid) {
            global $index, $scenario;
            if ($oid === '1.3.6.1.4.1.8886.18.3.6.1.1.1.10') {
                $GLOBALS['snmpRequests'][] = $oid;
                return array('.' . $oid . '.10100100' => 'RAISECOM ONU');
            }
            if ($oid === '1.3.6.1.4.1.8886.2.3233.3.12.1.2.1.11') {
                $GLOBALS['snmpRequests'][] = $oid;
                return array('.' . $oid . '.2686484481.100' => 'RAISECOM ONU');
            }
            if ($oid === '1.3.6.1.4.1.8886.18.2.6.1.1.1.12') {
                $GLOBALS['snmpRequests'][] = $oid;
                return array('.' . $oid . '.10100100' => 'RAISECOM ONU');
            }
            if ($oid === '1.3.6.1.4.1.8886.2.3233.3.12.7.2.1.4') {
                $GLOBALS['snmpRequests'][] = $oid;
                if ($scenario === 'poll-onu-xgs-rf-missing') {
                    return array();
                }
                return array('.' . $oid . '.2686484481.100.1' => '1');
            }
            if ($oid === '1.3.6.1.4.1.8886.18.3.6.10.1.1.2' ||
                $oid === '1.3.6.1.4.1.8886.2.3233.3.6.7.2.1.2') {
                $GLOBALS['snmpRequests'][] = $oid;
                if ($scenario === 'poll-onu-gpon-rf-unsupported') {
                    return array();
                }
                if (strpos($oid, '8886.18.') !== false) {
                    return array('.' . $oid . '.815406369' => '1');
                }
                return array();
            }
            if ($oid === '1.3.6.1.4.1.8886.2.3233.3.6.1.4.1.7') {
                $GLOBALS['snmpRequests'][] = $oid;
                if ($scenario === 'poll-onu-gpon-unsupported') {
                    $this->error = 'No Such Object';
                    return false;
                }
                $rows = array();
                foreach (array(1, 2, 3, 4, 5, 10, 100) as $onuId) {
                    $rows['.' . $oid . '.' . (10100000 + $onuId)] = '0';
                }
                return $rows;
            }
            if ($oid === '1.3.6.1.4.1.8886.2.3233.3.12.3.3.1.2') {
                $GLOBALS['snmpRequests'][] = $oid;
                if (in_array($scenario, array('poll-onu-hgu', 'poll-onu-xgs-hgu'), true)) {
                    return array();
                }
                return array('.' . $oid . '.2686484481.100.1' => '0');
            }
            if ($oid === '1.3.6.1.4.1.8886.2.11.15.2.1.15') {
                if (in_array($scenario, array('poll-temp-walk-failure', 'view-temp-walk-failure'), true)) { return false; }
                if (in_array($scenario, array('poll-temp-empty', 'view-temp-empty'), true)) { return array(); }
                $sensors = array(
                    '.' . $oid . '.1115848705' => 'Environment',
                    '.' . $oid . '.1115848706' => $scenario === 'view-temp-escape' ? 'Switch: Chip' : 'Switch Chip',
                    '.' . $oid . '.1115848707' => 'PON Chip',
                );
                if ($scenario === 'poll-temp-missing') { unset($sensors['.' . $oid . '.1115848705']); }
                if (in_array($scenario, array('poll-temp-ambiguous', 'view-temp-ambiguous'), true)) {
                    $sensors['.' . $oid . '.222'] = 'Environment';
                }
                if (in_array($scenario, array('poll-temp-extra', 'view-temp-extra'), true)) {
                    $sensors['.' . $oid . '.333'] = 'Additional Sensor';
                }
                return $sensors;
            }
            if ($oid === '1.3.6.1.2.1.31.1.1.1.6') {
                return in_array($scenario, array('poll-walk-failure', 'poll-short-walk'), true)
                    ? false : array($oid . '.' . $index => '0');
            }
            if ($oid === '1.3.6.1.2.1.31.1.1.1.10') {
                return $scenario === 'poll-fallback' ? array() : array($oid . '.' . $index => '17637031');
            }
            if ($oid === '1.3.6.1.2.1.10.7.2.1.1') {
                if ($scenario === 'view-no-dot3') { return false; }
                return array('ethernet' => '539000833', 'pon' => $index);
            }
            if ($scenario === 'poll-cpu-multi' &&
                in_array($oid, array(
                    '1.3.6.1.4.1.8886.18.1.7.1.1.1.4',
                    '1.3.6.1.4.1.8886.2.11.3.2.1.2',
                ), true)) {
                return array($oid . '.1.1' => '2500', $oid . '.2.1' => '5000');
            }
            if ($scenario === 'poll-onu-status-bulk' && $oid === '1.3.6.1.4.1.8886.18.3.1.3.1.1.17') {
                return array('.' . $oid . '.276889601' => '1', '.' . $oid . '.276889602' => '2',
                    '.' . $oid . '.276889603' => '1');
            }
            return array($oid . '.1.1' => '2500');
        }
    }

    class GraphResult implements IteratorAggregate {
        private $rows;
        public function __construct($rows) { $this->rows = $rows; }
        public function fetch($mode = null) { return array_shift($this->rows) ?: false; }
        public function fetchAll($mode = null) { $rows = $this->rows; $this->rows = array(); return $rows; }
        public function fetchColumn() { $row = $this->fetch(); return $row ? reset($row) : false; }
        public function getIterator(): Traversable { return new ArrayIterator($this->rows); }
    }
    class GraphStatement {
        private $sql;
        private $result;
        public function __construct($sql) { $this->sql = $sql; }
        public function execute($values = array()) {
            global $metricUpdates, $deviceTypeUpdates;
            if (strpos($this->sql, 'UPDATE OLT_STATUS_CACHE SET TEMPERATURE') !== false) {
                $metricUpdates[] = $values;
            }
            if (strpos($this->sql, 'UPDATE CUSTOMERS SET DEVICE_TYPE') !== false) {
                $deviceTypeUpdates[] = $values;
            }
            if (strpos($this->sql, 'SELECT PON.SLOT_ID, PON.PORT_ID') !== false) {
                $this->result = new GraphResult(array(
                    array('SLOT_ID' => 1, 'PORT_ID' => 1),
                    array('SLOT_ID' => 1, 'PORT_ID' => 2),
                ));
            }
            return true;
        }
        public function fetch($mode = null) { return $this->result->fetch($mode); }
    }
    class GraphDatabase {
        public function beginTransaction() { return true; }
        public function commit() { return true; }
        public function prepare($sql) { return new GraphStatement($sql); }
        public function query($sql) {
            global $portType, $scenario, $isOnu;
            if (strpos($sql, 'GET_LOCK') !== false || strpos($sql, 'RELEASE_LOCK') !== false) {
                return new GraphResult(array(array('1')));
            }
            if (strpos($sql, 'SELECT PON.ID, PON.SLOT_ID') !== false) {
                return new GraphResult(array(array('ID' => 7, 'SLOT_ID' => 1, 'PORT_ID' => 1,
                    'IP_ADDRESS' => '192.0.2.1', 'PON_TYPE' => $portType, 'RO' => 'mock')));
            }
            if (strpos($sql, 'SELECT OLT.ID, OLT.NAME') !== false) {
                return new GraphResult(array(array('ID' => 1, 'OLT_NAME' => 'Test OLT',
                    'IP_ADDRESS' => '192.0.2.1', 'TYPE' => $portType, 'RO' => 'mock', 'RW' => 'mock')));
            }
            if ($isOnu && strpos($sql, 'SELECT CUSTOMERS.ID as ID') !== false) {
                if (in_array($scenario, array('poll-onu-timeout-circuit', 'poll-onu-timeout-retry', 'poll-onu-status-bulk'), true)) {
                    for ($i = 1; $i <= 5; $i++) {
                        $rows[] = array(
                            'ID' => 10 + $i, 'SN' => 'TESTONU' . $i, 'PORTS' => 1,
                            'HGU' => 'No', 'RF' => 'No', 'IP_ADDRESS' => '192.0.2.1',
                            'RO' => 'mock', 'PON_TYPE' => 'GPON',
                            'SLOT_ID' => 1, 'PORT_ID' => 1, 'PON_ONU_ID' => $i,
                        );
                    }
                    return new GraphResult($rows);
                }
                return new GraphResult(array(array(
                    'ID' => 10, 'SN' => 'TESTONU', 'PORTS' => $scenario === 'poll-onu-partial' ? 2 : 1,
                    'HGU' => in_array($scenario, array('poll-onu-hgu', 'poll-onu-xgs-hgu'), true) ? 'Yes' : 'No',
                    'RF' => in_array($scenario, array('poll-onu-xgs', 'poll-onu-rf-missing',
                        'poll-onu-xgs-rf-missing', 'poll-onu-gpon-rf-unsupported',
                        'poll-onu-gpon-rf-status-missing'), true) ? 'Yes' : 'No',
                    'IP_ADDRESS' => '192.0.2.1', 'RO' => 'mock', 'PON_TYPE' => $portType,
                    'SLOT_ID' => 1, 'PORT_ID' => 1, 'PON_ONU_ID' => $scenario === 'poll-onu-low' ? 10 : 100,
                )));
            }
            return new GraphResult(array());
        }
    }
    require_once dirname(__DIR__) . '/classes/db_connect_class.php';
    $connection = (new ReflectionClass('db_connect'))->newInstanceWithoutConstructor();
    $connection->db = new GraphDatabase();
    $instance = new ReflectionProperty('db_connect', 'instance');
    $instance->setAccessible(true);
    $instance->setValue(null, $connection);

    if (strpos($scenario, 'poll-') === 0) {
        if ($scenario === 'poll-output-error') { ob_start(); }
        if ($scenario === 'poll-onu-worker') {
            putenv('RASEPON_POLL_WORKER_IP=192.0.2.1');
            register_shutdown_function(function () {
                global $snmpRequests, $rrdUpdates;
                $polled = false;
                foreach ($snmpRequests as $request) {
                    if (is_array($request) && strpos($request[0], '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.') === 0) { $polled = true; }
                }
                if (!$polled || !empty($rrdUpdates['192.0.2.1_' . $GLOBALS['index'] . '_traffic.rrd'])) {
                    fwrite(STDERR, "ONU worker must poll its ONUs and skip OLT graphs\n");
                    exit(1);
                }
            });
        }
        require dirname(__DIR__) . '/update_rrd.php';
        if ($scenario === 'poll-output-error') {
            $output = ob_get_clean();
            if (!preg_match('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} \+05:45\] ERROR occurred: mock RRD error\R$/', $output)) {
                throw new RuntimeException('RRD error output lacks a timestamp');
            }
        }
        $index = $testPonIndex;
        $base = '192.0.2.1_' . $index;
        if (($rrdUpdates[$base . '_traffic.rrd'] ?? array()) !== array('N:0:17637031')) {
            throw new RuntimeException('Traffic was not updated exactly once');
        }
        if (($rrdUpdates[$base . '_broadcast.rrd'] ?? array()) !== array('N:0:73949') ||
            ($rrdUpdates[$base . '_multicast.rrd'] ?? array()) !== array('N:0:47404')) {
            throw new RuntimeException('PON packet counters were not updated');
        }
        $unicast = $rrdUpdates[$base . '_unicast.rrd'] ?? array();
        if ($unicast !== ($scenario === 'poll-invalid' ? array() : array('N:0:115'))) {
            throw new RuntimeException('Invalid or missing unicast counter handling');
        }
        if ($isOnu) {
            if (in_array($scenario, array('poll-onu-high', 'poll-onu-xgs', 'poll-onu-epon'), true) &&
                ($deviceTypeUpdates !== array(array(
                    ':id' => 10,
                    ':device_type' => 'RAISECOM ONU',
                    ':current_device_type' => 'RAISECOM ONU',
                )))) {
                throw new RuntimeException('ONU device type was not persisted');
            }
            $trafficUpdates = $rrdUpdates['TESTONU_traffic.rrd'] ?? array();
            $multiOnuScenario = in_array($scenario, array(
                'poll-onu-timeout-circuit', 'poll-onu-timeout-retry', 'poll-onu-status-bulk'
            ), true);
            if (!$multiOnuScenario) {
                if ($scenario === 'poll-onu-status-fail') {
                    $expectedTraffic = array();
                } elseif ($portType === 'EPON') {
                    $expectedTraffic = array('N:0:17637031');
                } elseif ($scenario === 'poll-onu-counters-fail') {
                    $expectedTraffic = array('N:U:U');
                } elseif ($scenario === 'poll-onu-gpon-unsupported') {
                    $expectedTraffic = array('N:123:456');
                } elseif ($scenario === 'poll-onu-xgs-hgu') {
                    $expectedTraffic = array('N:0:0');
                } else {
                    $expectedTraffic = array('N:123:456');
                }
                if ($trafficUpdates !== $expectedTraffic) {
                    throw new RuntimeException('ONU aggregate traffic was not updated');
                }
                if ($scenario === 'poll-onu-rf-missing') {
                    $rfOid = $portType === 'XGSPON'
                        ? '1.3.6.1.4.1.8886.2.3233.3.12.7.2.1.10.2686484481.100.1'
                        : '1.3.6.1.4.1.8886.18.3.6.10.1.1.8.815406369';
                    if (!in_array($rfOid, $snmpRequests, true)) {
                        throw new RuntimeException('Incorrect RF power OID or index');
                    }
                }
                if ($scenario === 'poll-onu-xgs-rf-missing') {
                    $rfOid = '1.3.6.1.4.1.8886.2.3233.3.12.7.2.1.10.2686484481.100.1';
                    if (in_array($rfOid, $snmpRequests, true) ||
                        !in_array('1.3.6.1.4.1.8886.2.3233.3.12.7.2.1.4', $snmpRequests, true)) {
                        throw new RuntimeException('Unavailable XGSPON CATV row was polled directly');
                    }
                }
                if ($scenario === 'poll-onu-gpon-rf-unsupported') {
                    $rfOids = array_filter($snmpRequests, function ($request) {
                        return is_string($request) &&
                            (strpos($request, '1.3.6.1.4.1.8886.18.3.6.10.1.1.8.') === 0 ||
                             strpos($request, '1.3.6.1.4.1.8886.2.3233.3.6.7.2.1.8.') === 0);
                    });
                    if ($rfOids) {
                        throw new RuntimeException('Unavailable GPON RF row was polled directly');
                    }
                }
                if ($scenario === 'poll-onu-gpon-rf-status-missing') {
                    $rfOids = array_filter($snmpRequests, function ($request) {
                        return is_string($request) &&
                            (strpos($request, '1.3.6.1.4.1.8886.18.3.6.10.1.1.8.') === 0 ||
                             strpos($request, '1.3.6.1.4.1.8886.2.3233.3.6.7.2.1.8.') === 0);
                    });
                    if ($rfOids) {
                        throw new RuntimeException('Missing GPON RF status row triggered a power poll');
                    }
                }
            }
            if (!$multiOnuScenario && !in_array($scenario, array('poll-onu-status-fail', 'poll-onu-epon'), true)) {
                $aggregateRequests = array_values(array_filter($snmpRequests, function ($request) {
                    return is_array($request) &&
                        (strpos($request[0], '1.3.6.1.4.1.8886.2.3233.3.6.1.4.1.7.') === 0 ||
                         strpos($request[0], '1.3.6.1.4.1.8886.2.3233.3.12.1.4.1.7.') === 0);
                }));
                $expectedAggregateOid = $portType === 'XGSPON'
                    ? '1.3.6.1.4.1.8886.2.3233.3.12.1.4.1.7.2686484481.100'
                    : '1.3.6.1.4.1.8886.2.3233.3.6.1.4.1.7.' .
                        ($scenario === 'poll-onu-low' ? '10100010' : '10100100');
                if ($scenario === 'poll-onu-gpon-unsupported') {
                    if (count($aggregateRequests) !== 0) {
                        throw new RuntimeException('Unsupported GPON traffic row was polled directly');
                    }
                    $trafficWalks = array_filter($snmpRequests, function ($request) {
                        return $request === '1.3.6.1.4.1.8886.2.3233.3.6.1.4.1.7';
                    });
                    if (count($trafficWalks) !== 1) {
                        throw new RuntimeException('Unsupported GPON traffic walk was not cached');
                    }
                } elseif (count($aggregateRequests) !== 1 || $aggregateRequests[0][0] !== $expectedAggregateOid) {
                    throw new RuntimeException('Incorrect per-ONU aggregate counter OID: ' . json_encode($aggregateRequests));
                }
            }
            $ethernetRequests = array_values(array_filter($snmpRequests, function ($request) {
                return is_array($request) &&
                    (strpos($request[0], '1.3.6.1.4.1.8886.2.3233.3.12.3.3.1.2.') === 0 ||
                     strpos($request[0], '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.') === 0 ||
                     strpos($request[0], '1.3.6.1.4.1.8886.18.2.6.3.3.1.6.') === 0);
            }));
            foreach ($snmpRequests as $request) {
                if (!is_array($request) || count($request) <= 2 ||
                    strpos($request[0], '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.') === 0 ||
                    strpos($request[0], '1.3.6.1.4.1.8886.2.3233.3.12.3.3.1.2.') === 0 ||
                    strpos($request[0], '1.3.6.1.4.1.8886.18.2.6.3.3.1.6.') === 0) {
                    continue;
                }
                $pairs = array();
                foreach ($request as $oid) {
                    if (strpos($oid, '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.') === 0 ||
                        strpos($oid, '1.3.6.1.4.1.8886.2.3233.3.12.3.3.1.2.') === 0 ||
                        strpos($oid, '1.3.6.1.4.1.8886.18.2.6.3.3.1.6.') === 0 ||
                        strpos($oid, '1.3.6.1.4.1.8886.18.3.6.5.2.1.15.') === 0 ||
                        strpos($oid, '1.3.6.1.4.1.8886.2.3233.3.12.3.3.1.15.') === 0 ||
                        strpos($oid, '1.3.6.1.4.1.8886.18.2.6.3.3.1.23.') === 0) {
                        $pairs[] = $oid;
                    }
                }
                for ($i = 0; $i + 1 < count($pairs); $i += 2) {
                    $ethernetRequests[] = array($pairs[$i], $pairs[$i + 1]);
                }
            }
            if ($scenario === 'poll-onu-timeout-circuit') {
                $requested = array_map(function ($request) { return $request[0]; }, $ethernetRequests);
                if (count($requested) !== 1 || $requested[0] !== '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.10101001') {
                    throw new RuntimeException('Degraded OLT was retried instead of being paused');
                }
            } elseif ($scenario === 'poll-onu-status-bulk') {
                $statusGets = array();
                foreach ($snmpRequests as $request) {
                    if (is_string($request) && strpos($request, '1.3.6.1.4.1.8886.18.3.1.3.1.1.17.') === 0) {
                        $statusGets[] = $request;
                    }
                }
                $requested = array_map(function ($request) { return $request[0]; }, $ethernetRequests);
                sort($requested);
                $onlineIndexes = array(
                    '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.10101001',
                    '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.10103001',
                    '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.10104001',
                    '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.10105001',
                );
                if ($statusGets !== array('1.3.6.1.4.1.8886.18.3.1.3.1.1.17.276889604',
                        '1.3.6.1.4.1.8886.18.3.1.3.1.1.17.276889605') ||
                    array_diff($requested, $onlineIndexes)) {
                    throw new RuntimeException('Bulk ONU status walk was not used or offline ONU was polled');
                }
            } elseif ($scenario === 'poll-onu-timeout-retry') {
                $requested = array_map(function ($request) { return $request[0]; }, $ethernetRequests);
                $requested = array_values(array_unique($requested));
                sort($requested);
                if ($requested) {
                    throw new RuntimeException('Degraded OLT retried ONU polling in the same cycle');
                }
            } elseif (in_array($scenario, array('poll-onu-status-fail', 'poll-onu-hgu', 'poll-onu-xgs-hgu'), true)) {
                if ($ethernetRequests) { throw new RuntimeException('Unexpected ONU Ethernet poll'); }
            } else {
                $onuIndex = $scenario === 'poll-onu-low' ? '10110001' :
                    ($scenario === 'poll-onu-epon' ? '10200001' :
                    (in_array($scenario, array('poll-onu-xgs', 'poll-onu-xgs-rf-missing'), true)
                        ? '2686484481.100.1' : '815406369'));
                $inOid = $scenario === 'poll-onu-epon' ? '1.3.6.1.4.1.8886.18.2.6.3.3.1.6.' :
                    ($portType === 'XGSPON' ? '1.3.6.1.4.1.8886.2.3233.3.12.3.3.1.2.' :
                    '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.');
                $outOid = $scenario === 'poll-onu-epon' ? '1.3.6.1.4.1.8886.18.2.6.3.3.1.23.' :
                    ($portType === 'XGSPON' ? '1.3.6.1.4.1.8886.2.3233.3.12.3.3.1.15.' :
                    '1.3.6.1.4.1.8886.18.3.6.5.2.1.15.');
                if (count($ethernetRequests) !== 1 ||
                    $ethernetRequests[0][0] !== $inOid . $onuIndex ||
                    $ethernetRequests[0][1] !== $outOid . $onuIndex) {
                    throw new RuntimeException('Incorrect ONU Ethernet index: ' . json_encode($ethernetRequests));
                }
                $first = $scenario === 'poll-onu-partial' ? 'N:123:U' :
                    ($scenario === 'poll-onu-counters-fail' ? 'N:U:U' : 'N:123:456');
                if (($rrdUpdates['TESTONU_1.rrd'] ?? array()) !== array($first)) {
                    throw new RuntimeException('Incorrect ONU Ethernet counters');
                }
                if ($scenario === 'poll-onu-partial' &&
                    ($ethernetRequests[0][2] !== '1.3.6.1.4.1.8886.18.3.6.5.2.1.2.815406370' ||
                     ($rrdUpdates['TESTONU_2.rrd'] ?? array()) !== array('N:777:888'))) {
                    throw new RuntimeException('Incorrect second ONU Ethernet port');
                }
                $power = $rrdUpdates['TESTONU_power.rrd'] ?? array();
                $recvPower = $scenario === 'poll-onu-epon' ? '1.76' : '0';
                $expectedPower = in_array($scenario, array('poll-onu-power-fail', 'poll-onu-counters-fail'), true) ? array() :
                    array('N:' . $recvPower . ':-20:' . (
                        in_array($scenario, array('poll-onu-rf-missing', 'poll-onu-xgs-rf-missing',
                            'poll-onu-gpon-rf-unsupported', 'poll-onu-gpon-rf-status-missing'), true)
                            ? 'U' : ($scenario === 'poll-onu-xgs' ? '100' : '0')
                    ));
                if ($power !== $expectedPower) { throw new RuntimeException('Incorrect ONU power update'); }
            }
        }
        $batched = array_values(array_filter($snmpRequests, function ($request) {
            global $index;
            $indexSuffix = '.' . $index;
            return is_array($request) &&
                strpos($request[0], '1.3.6.1.2.1.31.1.1.1.') === 0 &&
                substr($request[0], -strlen($indexSuffix)) === $indexSuffix;
        }));
        $fullPONBatches = array_values(array_filter($batched, function ($request) {
            return count($request) === 8;
        }));
        if (count($fullPONBatches) !== 1 ||
            $fullPONBatches[0][0] !== '1.3.6.1.2.1.31.1.1.1.6.' . $index ||
            $fullPONBatches[0][7] !== '1.3.6.1.2.1.31.1.1.1.12.' . $index) {
            throw new RuntimeException('Incorrect PON counter request');
        }
        $expectedRetries = in_array($scenario, array('poll-short-walk', 'poll-short', 'poll-invalid'), true) ? 1 : 0;
        if (count($fullPONBatches) !== 1 || count($batched) < 1 + $expectedRetries) {
            throw new RuntimeException('Unexpected PON counter retry requests');
        }
        $tempFailure = in_array($scenario, array('poll-temp-walk-failure', 'poll-temp-empty', 'poll-temp-missing',
            'poll-temp-ambiguous', 'poll-temp-read-failure', 'poll-temp-invalid'), true);
        $temp = $portType !== 'XGSPON' ? '100' :
            ($tempFailure ? 'U' : ($scenario === 'poll-temp-negative' ? '-5' : '42'));
        if (($rrdUpdates['192.0.2.1_temp.rrd'] ?? array()) !== array('N:' . $temp)) {
            throw new RuntimeException('Incorrect temperature RRD update');
        }
        $expectedCpuUpdate = $scenario === 'poll-cpu-multi' ? 'N:25:50' : 'N:25';
        if (($rrdUpdates['192.0.2.1_cpu.rrd'] ?? array()) !== array($expectedCpuUpdate)) {
            throw new RuntimeException('Incorrect CPU percentage RRD update');
        }
        if (($rrdUpdates['192.0.2.1_539000833_traffic.rrd'] ?? array()) !== array('N:0:17637031')) {
            throw new RuntimeException('TenGigabit interface counters were not collected');
        }
        $expectedCache = $temp === 'U' ? null : (float) $temp;
        if (count($metricUpdates) !== 1 || $metricUpdates[0][':temperature'] !== $expectedCache) {
            throw new RuntimeException('Incorrect cached OLT temperature');
        }
        $expectedCpuAverage = $scenario === 'poll-cpu-multi' ? 37.5 : 25.0;
        if ($metricUpdates[0][':cpu'] !== $expectedCpuAverage) {
            throw new RuntimeException('Incorrect cached CPU percentage');
        }
        $tempOid = '1.3.6.1.4.1.8886.2.11.15.2.1.3.1115848705';
        if ($portType === 'XGSPON' && !$tempFailure && !in_array($tempOid, $snmpRequests, true)) {
            throw new RuntimeException('Environment sensor OID was not discovered');
        }
        if ($scenario === 'poll-temp-missing' &&
            in_array($tempOid, $snmpRequests, true)) {
            throw new RuntimeException('Missing sensor was selected');
        }
        if ($portType === 'XGSPON' && !in_array($scenario, array('poll-temp-walk-failure', 'poll-temp-empty'), true)) {
            $environment = $scenario === 'poll-temp-negative' ? '-5' :
                (in_array($scenario, array('poll-temp-read-failure', 'poll-temp-invalid'), true) ? 'U' : '42');
            if ($scenario !== 'poll-temp-missing' &&
                ($rrdUpdates['192.0.2.1_temp_1115848705.rrd'] ?? array()) !== array('N:' . $environment)) {
                throw new RuntimeException('Environment sensor history missing');
            }
            if (($rrdUpdates['192.0.2.1_temp_1115848706.rrd'] ?? array()) !== array('N:42') ||
                ($rrdUpdates['192.0.2.1_temp_1115848707.rrd'] ?? array()) !==
                    array('N:' . ($scenario === 'poll-temp-partial' ? 'U' : '58'))) {
                throw new RuntimeException('Chip sensor histories missing or incorrect');
            }
            if (!in_array('DS:temp:GAUGE:1800:U:U', $rrdCreates['192.0.2.1_temp_1115848706.rrd'], true)) {
                throw new RuntimeException('Sensor RRD does not accept negative temperatures');
            }
            if ($scenario === 'poll-temp-ambiguous' &&
                ($rrdUpdates['192.0.2.1_temp_222.rrd'] ?? array()) !== array('N:100')) {
                throw new RuntimeException('Multiple environment sensors were not collected');
            }
            if ($scenario === 'poll-temp-extra' &&
                ($rrdUpdates['192.0.2.1_temp_333.rrd'] ?? array()) !== array('N:100')) {
                throw new RuntimeException('Additional sensor was not collected');
            }
        }
        $tempDs = $portType === 'XGSPON' ? 'DS:temp:GAUGE:1800:U:U' : 'DS:temp:GAUGE:1800:0:100';
        if (!in_array($tempDs, $rrdCreates['192.0.2.1_temp.rrd'], true)) {
            throw new RuntimeException('Incorrect temperature RRD bounds');
        }
        if (strpos($scenario, 'poll-temp-tune') === 0 || $scenario === 'poll-temp-unbounded' ||
            $scenario === 'poll-temp-info-failure') {
            $ready = prepare_xgspon_temperature_rrd('existing.rrd');
            $failure = in_array($scenario, array('poll-temp-tune-failure', 'poll-temp-info-failure'), true);
            if ($ready === $failure) { throw new RuntimeException('Incorrect temperature RRD readiness'); }
            $expectedTunes = in_array($scenario, array('poll-temp-unbounded', 'poll-temp-info-failure'), true) ? 0 : 1;
            if (count($rrdTunes) !== $expectedTunes || ($expectedTunes &&
                $rrdTunes[0][1] !== array('--minimum', 'temp:U', '--maximum', 'temp:U'))) {
                throw new RuntimeException('Incorrect temperature RRD tuning');
            }
        }
    } elseif (strpos($scenario, 'view-') === 0) {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = array('olt_id' => '1', 'type' => 'graphs');
        ob_start();
        require dirname(__DIR__) . '/olt_info.php';
        $html = ob_get_clean();
        if ($scenario === 'view-status-failure') {
            if (strpos($html, 'OLT status could not be read') === false || $rrdGraphs) {
                throw new RuntimeException('Failed OLT status was not reported');
            }
            exit;
        }
        if ($scenario === 'view-gpon') {
            $tempOpts = $rrdGraphs['192.0.2.1_temp.gif'] ?? array();
            if (!preg_grep('/^DEF:temp=.*192\.0\.2\.1_temp\.rrd:temp:AVERAGE$/', $tempOpts)) {
                throw new RuntimeException('GPON temperature graph changed');
            }
            exit;
        }
        $ponGraph = '192.0.2.1_2686484481_traffic.gif';
        $otherPonGraph = '192.0.2.1_2686517249_traffic.gif';
        if (!isset($rrdGraphs[$ponGraph], $rrdGraphs[$otherPonGraph]) ||
            ($scenario !== 'view-no-dot3' && !isset($rrdGraphs['192.0.2.1_539000833_traffic.gif']))) {
            throw new RuntimeException('OLT graph interfaces missing');
        }
        if (count(array_filter($rrdGraphCalls, function ($file) use ($ponGraph) {
            return $file === $ponGraph;
        })) !== 1 || strpos($html, 'PON 1/2 traffic') === false) {
            throw new RuntimeException('PON graph missing or duplicated');
        }
        if ($scenario === 'view-error' &&
            (strpos($html, 'mock RRD error') === false || strpos($html, 'src="rrd/' . $ponGraph . '"') !== false)) {
            throw new RuntimeException('Failed PON graph not reported correctly');
        }
        if ($scenario === 'view-temp-error' &&
            (strpos($html, 'Unable to generate temperature graph: mock RRD error') === false ||
                strpos($html, 'src="rrd/192.0.2.1_temp.gif"') !== false)) {
            throw new RuntimeException('Failed temperature graph not reported correctly');
        }
        if (in_array($scenario, array('view-temp-walk-failure', 'view-temp-empty'), true)) {
            $error = $scenario === 'view-temp-empty' ? 'No temperature graph data available' : 'Unable to discover temperature sensors';
            if (strpos($html, $error) === false || isset($rrdGraphs['192.0.2.1_temp.gif'])) {
                throw new RuntimeException('Failed temperature discovery was not reported');
            }
        } elseif (in_array('--lower-limit=0', $rrdGraphs['192.0.2.1_temp.gif'], true)) {
            throw new RuntimeException('Temperature graph clips negative values');
        }
        if (!in_array($scenario, array('view-temp-walk-failure', 'view-temp-empty', 'view-temp-missing-rrd',
            'view-temp-legacy-missing', 'view-temp-escape', 'view-temp-ambiguous'), true)) {
            $tempOptions = implode("\n", $rrdGraphs['192.0.2.1_temp.gif']);
            foreach (array('Environment (1115848705)', 'Switch Chip (1115848706)', 'PON Chip (1115848707)',
                '192.0.2.1_temp.rrd:temp:AVERAGE', '192.0.2.1_temp_1115848706.rrd:temp:AVERAGE',
                '192.0.2.1_temp_1115848707.rrd:temp:AVERAGE') as $expected) {
                if (strpos($tempOptions, $expected) === false) {
                    throw new RuntimeException('Temperature series missing: ' . $expected);
                }
            }
        }
        if ($scenario === 'view-temp-missing-rrd' &&
            (strpos($html, 'Temperature data unavailable for PON Chip') === false ||
                strpos(implode("\n", $rrdGraphs['192.0.2.1_temp.gif']), 'Switch Chip') === false)) {
            throw new RuntimeException('Partial temperature graph missing or not reported');
        }
        if ($scenario === 'view-temp-escape' &&
            strpos(implode("\n", $rrdGraphs['192.0.2.1_temp.gif']), 'Switch\\: Chip') === false) {
            throw new RuntimeException('Sensor label was not escaped for RRDtool');
        }
        if ($scenario === 'view-temp-legacy-missing' &&
            strpos(implode("\n", $rrdGraphs['192.0.2.1_temp.gif']), '192.0.2.1_temp_1115848705.rrd:temp:AVERAGE') === false) {
            throw new RuntimeException('Environment graph did not use available sensor history');
        }
        if ($scenario === 'view-temp-ambiguous') {
            $tempOptions = implode("\n", $rrdGraphs['192.0.2.1_temp.gif']);
            if (strpos($tempOptions, '192.0.2.1_temp_222.rrd:temp:AVERAGE') === false ||
                strpos($tempOptions, '192.0.2.1_temp_1115848705.rrd:temp:AVERAGE') === false) {
                throw new RuntimeException('Multiple environment sensors not graphed independently');
            }
        }
        if ($scenario === 'view-temp-extra' &&
            strpos(implode("\n", $rrdGraphs['192.0.2.1_temp.gif']), 'Additional Sensor (333)') === false) {
            throw new RuntimeException('Additional sensor was not graphed');
        }
        if ($scenario === 'view-no-dot3' && strpos($html, 'Unable to discover Ethernet graph ports') === false) {
            throw new RuntimeException('Failed Ethernet discovery was not reported');
        }
        if ($scenario === 'view-description-failure' &&
            (strpos($html, 'PON 1/1 traffic') === false || strpos($html, 'Interface 539000833 traffic') === false)) {
            throw new RuntimeException('Failed interface descriptions were not handled');
        }
        if (!in_array('1.3.6.1.4.1.8886.2.1.1.21.0', $snmpRequests, true)) {
            throw new RuntimeException('XGS-PON status OID not used');
        }
    } else {
        $type = $scenario === 'detail-packet-xgs' ? 'unicast' : 'traffic';
        $_GET = array('id' => '7', 'type' => $type);
        ob_start();
        require dirname(__DIR__) . '/graph_pon.php';
        ob_end_clean();
        $graph = '192.0.2.1_' . $index . '_' . $type . '.gif';
        if (!isset($rrdGraphs[$graph]) ||
            strpos(implode(' ', $rrdGraphs[$graph]), '192.0.2.1_' . $index . '_' . $type . '.rrd') === false) {
            throw new RuntimeException('PON detail graph used the wrong RRD');
        }
    }
    exit;
}

foreach (array('poll-xgs', 'poll-fallback', 'poll-walk-failure', 'poll-invalid', 'poll-short', 'poll-short-walk', 'poll-epon', 'poll-gpon', 'poll-cpu-multi',
    'poll-onu-low', 'poll-onu-high', 'poll-onu-partial', 'poll-onu-power-fail', 'poll-onu-counters-fail',
    'poll-onu-rf-missing', 'poll-onu-xgs-rf-missing', 'poll-onu-gpon-rf-unsupported', 'poll-onu-gpon-rf-status-missing', 'poll-onu-gpon-unsupported', 'poll-onu-status-fail', 'poll-onu-hgu', 'poll-onu-xgs-hgu', 'poll-onu-epon', 'poll-onu-xgs',
    'poll-onu-timeout-circuit', 'poll-onu-timeout-retry', 'poll-onu-status-bulk', 'poll-onu-worker', 'poll-output-error',
    'poll-temp-negative', 'poll-temp-walk-failure', 'poll-temp-empty', 'poll-temp-missing', 'poll-temp-ambiguous', 'poll-temp-read-failure', 'poll-temp-invalid', 'poll-temp-partial', 'poll-temp-extra',
    'poll-temp-tune', 'poll-temp-tune-failure', 'poll-temp-unbounded', 'poll-temp-info-failure',
    'view-xgs', 'view-error', 'view-temp-error', 'view-temp-walk-failure', 'view-temp-empty', 'view-temp-missing-rrd', 'view-temp-legacy-missing',
    'view-temp-escape', 'view-temp-ambiguous', 'view-temp-extra', 'view-gpon', 'view-no-dot3', 'view-description-failure', 'view-status-failure',
    'detail-xgs', 'detail-packet-xgs', 'detail-gpon') as $scenario) {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($scenario);
    passthru($command, $status);
    if ($status !== 0) {
        throw new RuntimeException($scenario . ' failed');
    }
}
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' poll-onu-counters-fail 2>&1';
exec($command, $logLines, $status);
if ($status !== 0) { throw new RuntimeException('Timestamp log scenario failed'); }
$log = implode("\n", $logLines);
$timestamp = '\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} \+05:45\] ';
if (!preg_match('/' . $timestamp . 'SNMP multi-get failed or returned incomplete results for 192\.0\.2\.1 .*Mock timeout/', $log) ||
    !preg_match('/' . $timestamp . 'update_rrd completed in \d+\.\d{2} seconds\./', $log)) {
    throw new RuntimeException('Poller error or completion log lacks a timestamp');
}
echo "PON graph tests passed.\n";
