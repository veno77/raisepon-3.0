<?php
// Run with: php tests/pon_discovery_test.php
require_once dirname(__DIR__) . '/classes/pon_class.php';

$pon = new pon();
$cases = array(
    array('EPON', 0, 1, 1),
    array('GPON', 7, 16, 464),
    array('XGSPON', 3, 8, $pon->type3ponid(3, 8)),
);

foreach ($cases as $case) {
    list($type, $slot, $port, $index) = $case;
    $decoded = pon::decode_discovered_port_index($index, $type);
    if ($decoded !== array('slot' => $slot, 'port' => $port)) {
        throw new RuntimeException('PON index decode failed for ' . implode('/', $case));
    }
}

foreach (array(array(0, 'GPON'), array('bad', 'GPON'), array(1, 'UNKNOWN')) as $invalid) {
    try {
        pon::decode_discovered_port_index($invalid[0], $invalid[1]);
        throw new RuntimeException('Invalid PON index was accepted.');
    } catch (RuntimeException $expected) {
    }
}

echo 'PON discovery conversion tests passed.' . PHP_EOL;
