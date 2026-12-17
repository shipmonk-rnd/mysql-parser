<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\TestCase;
use function escapeshellarg;
use function shell_exec;
use const PHP_BINARY;

final class OpcacheTest extends TestCase
{

    /**
     * The opcache optimizer can compile a `switch` in a loop to code that frees the switch subject twice.
     * The heap is then corrupted, and PHP stops the process in a later memory operation.
     * The test suite can run without opcache, so a separate process with opcache parses the statements.
     */
    public function testParserDoesNotCorruptMemoryWithOpcache(): void
    {
        $command = escapeshellarg(PHP_BINARY)
            . ' -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.file_update_protection=0 '
            . escapeshellarg(__DIR__ . '/Data/opcache-script.php')
            . ' 2>&1';

        self::assertStringEndsWith('RESULT:parsed', (string) shell_exec($command));
    }

}
