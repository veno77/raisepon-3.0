<?php
// Run with: php tests/pon_graphs_test.php
if (isset($argv[1])) {
    $scenario = $argv[1];
    $portType = $scenario === 'poll-epon' ? 'EPON' :
        ($scenario === 'poll-gpon' || $scenario === 'detail-gpon' ? 'GPON' : 'XGSPON');
    $index = $portType === 'XGSPON' ? '2686484481' : '65';
    $rrdUpdates = array();
    $rrdGraphs = array();
    $rrdGraphCalls = array();
    $snmpRequests = array();

    define('SNMP_VALUE_PLAIN', 0);
    define('SNMP_VALUE_LIBRARY', 1);
    define('SNMP_OID_OUTPUT_NUMERIC', 0);
    function snmp_set_oid_output_format($value) {}
    function snmp_set_quick_print($value) {}
    function snmp_set_enum_print($value) {}
    function snmp_set_valueretrieval($value) {}
    function rrd_create($file, $opts) { return true; }
    function rrd_update($file, $values) {
        global $rrdUpdates;
        $rrdUpdates[basename($file)][] = $values[0];
        return true;
    }
    function rrd_graph($file, $opts) {
        global $rrdGraphs, $rrdGraphCalls, $scenario;
        $rrdGraphs[basename($file)] = $opts;
        $rrdGraphCalls[] = basename($file);
        if ($scenario === 'view-error' && strpos($file, '_2686484481_traffic.gif') !== false) {
            return false;
        }
        return array(500, 140);
    }
    function rrd_error() { return 'mock RRD error'; }

    class SNMP {
        const VERSION_1 = 1;
        const VERSION_2C = 2;
        public $valueretrieval, $oid_output_format, $quick_print, $enum_print;
        public function __construct(...$args) {}
        public function get($oids) {
            global $index, $scenario, $snmpRequests;
            $snmpRequests[] = $oids;
            if (!is_array($oids)) {
                if ($scenario === 'view-status-failure' && $oids === '1.3.6.1.4.1.8886.2.1.1.21.0') {
                    return false;
                }
                if (strpos($oids, '1.3.6.1.2.1.2.2.1.2.') === 0) {
                    if ($scenario === 'view-description-failure') { return false; }
                    return strpos($oids, $index) !== false ? 'gpon-olt-1/0/1' : 'uplink';
                }
                return '100';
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
            return array($oid . '.1.1' => '2500');
        }
    }

    class GraphResult implements IteratorAggregate {
        private $rows;
        public function __construct($rows) { $this->rows = $rows; }
        public function fetch($mode = null) { return array_shift($this->rows) ?: false; }
        public function fetchColumn() { $row = $this->fetch(); return $row ? reset($row) : false; }
        public function getIterator(): Traversable { return new ArrayIterator($this->rows); }
    }
    class GraphStatement {
        private $sql;
        private $result;
        public function __construct($sql) { $this->sql = $sql; }
        public function execute($values = array()) {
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
            global $portType;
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
        require dirname(__DIR__) . '/update_rrd.php';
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
        $batched = array_values(array_filter($snmpRequests, 'is_array'));
        if (count($batched[0]) !== 8 ||
            $batched[0][0] !== '1.3.6.1.2.1.31.1.1.1.6.' . $index ||
            $batched[0][7] !== '1.3.6.1.2.1.31.1.1.1.12.' . $index) {
            throw new RuntimeException('Incorrect PON counter request');
        }
        $expectedRequests = $scenario === 'poll-short-walk' ? 5 :
            ($scenario === 'poll-short' ? 4 : ($scenario === 'poll-invalid' ? 2 : 1));
        if (count($batched) !== $expectedRequests) {
            throw new RuntimeException('Unexpected PON counter retry requests');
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

foreach (array('poll-xgs', 'poll-fallback', 'poll-walk-failure', 'poll-invalid', 'poll-short', 'poll-short-walk', 'poll-epon', 'poll-gpon',
    'view-xgs', 'view-error', 'view-no-dot3', 'view-description-failure', 'view-status-failure',
    'detail-xgs', 'detail-packet-xgs', 'detail-gpon') as $scenario) {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($scenario);
    passthru($command, $status);
    if ($status !== 0) {
        throw new RuntimeException($scenario . ' failed');
    }
}
echo "PON graph tests passed.\n";
