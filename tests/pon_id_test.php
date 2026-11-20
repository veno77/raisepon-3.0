<?php
// Run with: php tests/pon_id_test.php
require_once dirname(__DIR__) . '/common.php';

$cases = array(
    array(0, 0, 0),
    array(1, 1, 1),
    array(17, 3, 1024),
    array(31, 63, 65535),
);

foreach ($cases as $case) {
    list($slot, $port, $onu) = $case;
    $decoded = id2type(type2id($slot, $port, $onu));
    if ($decoded !== array($slot, $port, $onu)) {
        throw new RuntimeException('ONU ID round-trip failed for ' . implode('/', $case));
    }
}

echo 'PON ID conversion tests passed.' . PHP_EOL;
