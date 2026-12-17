<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use LogicException;
use function explode;
use function file_get_contents;
use function trim;

/**
 * Hand-written statements whose verdict ServerAgreementTest checks against a real server.
 */
final class StatementFile
{

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAccepted(): iterable
    {
        return self::provide('accepted');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejected(): iterable
    {
        return self::provide('rejected');
    }

    /**
     * @return iterable<string, array{string}>
     */
    private static function provide(string $name): iterable
    {
        $content = file_get_contents(__DIR__ . "/Data/{$name}.sql");
        if ($content === false) {
            throw new LogicException("Cannot read {$name}.sql");
        }

        foreach (explode("\n;\n", trim($content)) as $index => $sql) {
            yield "#{$index} {$sql}" => [$sql];
        }
    }

}
