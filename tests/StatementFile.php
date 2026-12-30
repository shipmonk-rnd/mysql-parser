<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use LogicException;
use function array_map;
use function basename;
use function explode;
use function file_get_contents;
use function glob;
use function is_file;
use function str_replace;
use function trim;
use const GLOB_ONLYDIR;

/**
 * Hand-written statements whose verdict ServerAgreementTest checks against a real server.
 *
 * The files directly in Data are for the default sql_mode. A subdirectory has the files for the sql_mode in its name,
 * with `+` between the modes. The result of a statement there is different with the default sql_mode, see StatementFileTest.
 */
final class StatementFile
{

    /**
     * @return iterable<string, array{string, string}> SQL text and sql_mode
     */
    public static function provideAccepted(): iterable
    {
        return self::provide(['', ...self::getSqlModes()], 'accepted');
    }

    /**
     * @return iterable<string, array{string, string}> SQL text and sql_mode
     */
    public static function provideRejected(): iterable
    {
        return self::provide(['', ...self::getSqlModes()], 'rejected');
    }

    /**
     * @return iterable<string, array{string, string}> SQL text and sql_mode
     */
    public static function provideAcceptedWithSqlMode(): iterable
    {
        return self::provide(self::getSqlModes(), 'accepted');
    }

    /**
     * @return iterable<string, array{string, string}> SQL text and sql_mode
     */
    public static function provideRejectedWithSqlMode(): iterable
    {
        return self::provide(self::getSqlModes(), 'rejected');
    }

    /**
     * @return list<string>
     */
    private static function getSqlModes(): array
    {
        $directories = glob(__DIR__ . '/Data/*', GLOB_ONLYDIR);
        if ($directories === false || $directories === []) {
            throw new LogicException('Cannot find the directories with statements.');
        }

        return array_map(static fn (string $directory): string => str_replace('+', ',', basename($directory)), $directories);
    }

    /**
     * @param list<string> $sqlModes
     * @return iterable<string, array{string, string}>
     */
    private static function provide(
        array $sqlModes,
        string $name,
    ): iterable
    {
        foreach ($sqlModes as $sqlMode) {
            $file = __DIR__ . '/Data/' . str_replace(',', '+', $sqlMode) . "/{$name}.sql";
            if ($sqlMode !== '' && !is_file($file)) {
                continue;
            }

            $content = file_get_contents($file);
            if ($content === false) {
                throw new LogicException("Cannot read {$file}");
            }

            foreach (explode("\n;\n", trim($content)) as $index => $sql) {
                yield trim("{$sqlMode} #{$index} {$sql}") => [$sql, $sqlMode];
            }
        }
    }

}
