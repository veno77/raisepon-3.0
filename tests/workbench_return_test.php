<?php
// Run with: php tests/workbench_return_test.php
if (isset($argv[1])) {
    class ReturnResult {
        private $rows;
        public function __construct($rows) { $this->rows = $rows; }
        public function fetch($mode = null) { return array_shift($this->rows) ?: false; }
        public function fetchAll($mode = null) {
            if ($mode === PDO::FETCH_COLUMN) {
                return array_map(function ($row) { return reset($row); }, $this->rows);
            }
            return $this->rows;
        }
        public function fetchColumn() {
            $row = $this->fetch();
            return $row ? reset($row) : false;
        }
    }
    class ReturnStatement {
        private $sql;
        private $result;
        public function __construct($sql) { $this->sql = $sql; }
        public function execute($params = array()) {
            if (strpos($this->sql, 'SELECT NAME FROM OLT') !== false) {
                $rows = array(array('NAME' => 'OLT A'));
            } elseif (strpos($this->sql, 'SELECT PON.ID, PON.NAME') !== false) {
                $rows = array(array('NAME' => 'PON B', 'SLOT_ID' => 1, 'PORT_ID' => 2));
            } elseif (strpos($this->sql, 'SELECT ID, NAME FROM OLT') !== false) {
                $rows = array(array('ID' => '1', 'NAME' => 'OLT A'));
            } elseif (strpos($this->sql, 'SELECT DISTINCT CUSTOMERS.DEVICE_TYPE') !== false) {
                $rows = array(array('DEVICE_TYPE' => 'RC9510-W'));
            } elseif (strpos($this->sql, 'SELECT CUSTOMERS.ID, CUSTOMERS.NAME, ADDRESS, PHONE_NUMBER') !== false) {
                $rows = array(array(
                    'ID' => '7', 'NAME' => 'Test ONU', 'ADDRESS' => '', 'PHONE_NUMBER' => null,
                    'PON_ONU_ID' => 3, 'OLT' => 1, 'PON_PORT' => 2, 'SN' => 'SERIAL',
                    'IP_ADDRESS' => null, 'SERVICE' => null, 'AUTO' => 'NO', 'STATE' => 'YES',
                    'STATE_RF' => null, 'PORTS' => null,
                ));
            } elseif (strpos($this->sql, 'FROM CUSTOMERS') !== false) {
                $rows = array(array(
                    'ID' => '7', 'NAME' => 'Test ONU', 'ADDRESS' => '', 'PHONE_NUMBER' => '+359888123456', 'SERVICE_NAME' => '',
                    'SN' => 'SERIAL', 'OLT_ID' => '1', 'OLT_NAME' => 'OLT A', 'PON_ID' => '2',
                    'PON_OLT_ID' => '1', 'SLOT_ID' => 1, 'PORT_ID' => 2, 'PON_ONU_ID' => 3,
                    'PON_TYPE' => 'GPON', 'DIST' => null, 'CACHED_STATUS' => '1',
                    'CACHED_OFFLINE_REASON' => null, 'CACHED_RX_POWER' => null, 'STATUS_POLLED_AT' => null,
                ));
            } else {
                $rows = array();
            }
            $this->result = new ReturnResult($rows);
        }
        public function fetch($mode = null) { return $this->result->fetch($mode); }
        public function fetchAll($mode = null) { return $this->result->fetchAll($mode); }
        public function fetchColumn() { return $this->result->fetchColumn(); }
    }
    class ReturnDatabase {
        public function prepare($sql) { return new ReturnStatement($sql); }
        public function query($sql) {
            if (strpos($sql, 'SELECT ID, NAME, SLOT_ID, PORT_ID from PON') !== false) {
                return new ReturnResult(array(array('ID' => '2', 'NAME' => 'PON B', 'SLOT_ID' => 1, 'PORT_ID' => 2)));
            }
            if (strpos($sql, 'SELECT CUSTOMERS.ID, CUSTOMERS.NAME, ADDRESS') !== false) {
                return new ReturnResult(array(array('ID' => '7', 'NAME' => 'Test ONU', 'ADDRESS' => '', 'PHONE_NUMBER' => null,
                    'PON_ONU_ID' => 3, 'OLT' => 1, 'PON_PORT' => 2, 'SN' => 'SERIAL', 'IP_ADDRESS' => null,
                    'SERVICE' => null, 'AUTO' => 'NO', 'STATE' => 'YES', 'STATE_RF' => null, 'PORTS' => null)));
            }
            if (strpos($sql, 'SELECT DISTINCT CUSTOMERS.DEVICE_TYPE') !== false) {
                return new ReturnResult(array(array('RC9510-W')));
            }
            if (strpos($sql, 'SELECT ID, NAME from OLT') !== false) {
                return new ReturnResult(array(array('ID' => 1, 'NAME' => 'OLT A')));
            }
            if (strpos($sql, 'SELECT ID, NAME from SERVICES') !== false) {
                return new ReturnResult(array());
            }
            throw new RuntimeException('Unexpected query: ' . $sql);
        }
    }
    require_once dirname(__DIR__) . '/classes/db_connect_class.php';
    $connection = (new ReflectionClass('db_connect'))->newInstanceWithoutConstructor();
    $connection->db = new ReturnDatabase();
    $instance = new ReflectionProperty('db_connect', 'instance');
    $instance->setAccessible(true);
    $instance->setValue(null, $connection);
    session_start();
    $_SESSION['id'] = 1;
    $_SESSION['type'] = 9;
    $_SESSION['customer_edit_notice'] = 'Edited <success>';
    $_SERVER['PHP_SELF'] = 'index.php';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    if (strpos($argv[1], 'modal-') === 0) {
        $_POST = array('customers_id' => '7', 'submit_page' => strtoupper(substr($argv[1], 6)),
            'online' => 'YES', 'offline' => '', 'pending' => 'YES', 'search_name' => 'A & B',
            'search_address' => 'Main', 'search_phone_number' => '', 'search_sn' => '');
        require dirname(__DIR__) . '/customers_modal.php';
        exit;
    }
    if (strpos($argv[1], 'forward-') === 0) {
        $_POST = array('submit_page' => strtoupper(substr($argv[1], 8)), 'old_olt' => '1', 'old_pon_port' => '2',
            'online' => 'YES', 'offline' => '', 'pending' => 'YES', 'search_name' => 'A & B',
            'search_address' => 'Main', 'search_phone_number' => '', 'search_sn' => '');
        require dirname(__DIR__) . '/customers.php';
        exit;
    }
    if ($argv[1] === 'ajax') {
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    }
    $_POST = array('SUBMIT' => $argv[1] === 'search' ? 'SEARCH' : ($argv[1] === 'unassigned' ? 'UNASSIGNED' : 'LOAD'),
        'olt_id' => '1', 'pon_id' => '2', 'device_type' => 'RC9510-W', 'online' => 'YES', 'offline' => '', 'pending' => 'YES',
        'name' => 'A & B', 'address' => 'Main', 'phone_number' => '', 'sn' => '');
    require dirname(__DIR__) . '/index.php';
    exit;
}

function assert_return($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
foreach (array('load', 'search', 'unassigned', 'ajax') as $scenario) {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($scenario);
    exec($command, $output, $status);
    $html = implode("\n", $output);
    $output = array();
    assert_return($status === 0, "$scenario request failed");
    assert_return(strpos($html, 'Test ONU') !== false, "$scenario results missing");
    assert_return(strpos($html, 'data-label="Phone number"') !== false, "$scenario phone number column missing");
    if ($scenario === 'ajax') {
        assert_return(strpos($html, 'id="load"') === false && strpos($html, 'id="myModal"') === false, 'AJAX response contains full-page controls');
        continue;
    }
    assert_return(strpos($html, 'id="load"') !== false && strpos($html, 'id="search"') !== false, "$scenario filters missing");
    assert_return(substr_count($html, 'id="myModal"') === 1 && substr_count($html, 'id="output"') === 1, "$scenario has missing or duplicate controls");
    assert_return(strpos($html, 'data-server-results="true"') !== false, "$scenario results not marked for restoration");
    assert_return(strpos($html, 'Edited &lt;success&gt;') !== false, "$scenario edit notice missing or unescaped");
    if ($scenario === 'load') {
        assert_return(strpos($html, 'value="1" selected>OLT A') !== false && strpos($html, 'value="2" selected>PON B') !== false, 'OLT/PON selection lost');
        assert_return(strpos($html, 'name="offline" value="YES">') !== false, 'Offline filter was not preserved');
        assert_return(strpos($html, 'value="RC9510-W" selected>RC9510-W') !== false, 'Device type filter was not preserved');
        assert_return(strpos($html, 'OLT A / PON B (1/2)') !== false, 'PON title missing');
    }
    if ($scenario === 'search') {
        assert_return(strpos($html, 'value="A &amp; B"') !== false, 'Search filters lost or unescaped');
        assert_return(strpos($html, 'getCustomerSearch(') !== false && strpos($html, 'A &amp; B') !== false, 'Search edit context missing');
    }
}
foreach (array('load', 'search', 'unassigned') as $scenario) {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('forward-' . $scenario);
    exec($command, $output, $status);
    $html = implode("\n", $output);
    $output = array();
    assert_return($status === 0 && strpos($html, 'id="pageforward"') !== false, "$scenario forwarding failed");
    assert_return(strpos($html, 'name="SUBMIT" value="' . strtoupper($scenario) . '"') !== false, "$scenario forwarding mode missing");
    if ($scenario === 'load') {
        assert_return(strpos($html, 'name="offline" value=""') !== false, 'Forwarded status filters changed');
    }
    if ($scenario === 'search') {
        assert_return(strpos($html, 'name="name" value="A &amp; B"') !== false, 'Forwarded search filter changed or unescaped');
    }
}
foreach (array('load', 'search', 'unassigned') as $scenario) {
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('modal-' . $scenario);
    exec($command, $output, $status);
    $html = implode("\n", $output);
    $output = array();
    assert_return($status === 0 && strpos($html, 'name="submit_page" value="' . strtoupper($scenario) . '"') !== false, "$scenario modal context missing");
    assert_return(strpos($html, 'name="reapply_service" value="YES" checked') !== false, "$scenario modal does not reapply service by default");
    if ($scenario === 'load') {
        assert_return(strpos($html, 'name="offline" value=""') !== false, 'Modal status filter changed');
    }
    if ($scenario === 'search') {
        assert_return(strpos($html, 'name="search_name" value="A &amp; B"') !== false, 'Modal search filter changed or unescaped');
        assert_return(strpos($html, 'type="hidden" name="name"') === false, 'Search context collides with customer name');
    }
}
echo "Workbench return tests passed.\n";
