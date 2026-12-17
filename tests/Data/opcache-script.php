<?php declare(strict_types = 1);

use ShipMonk\MySqlParser\MySqlParser;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (ini_get('opcache.enable_cli') !== '1') {
    echo 'RESULT:opcache is off';
    exit;
}

$content = file_get_contents(__DIR__ . '/accepted.sql');
assert($content !== false);

$statements = preg_split('~\n;\n~', trim($content));
assert($statements !== false);

$parser = new MySqlParser();

foreach ($statements as $sql) {
    $parser->parse($sql);
    gc_collect_cycles(); // the process stops here when the heap is corrupted
}

echo 'RESULT:parsed';
