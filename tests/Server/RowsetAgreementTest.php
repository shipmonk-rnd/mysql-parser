<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParserTests\Ast\RowsetTest;
use ShipMonk\MySqlParserTests\TestParser;
use function bin2hex;
use function getenv;
use function random_bytes;
use function str_replace;

/**
 * Checks Statement::returnsRowset() against the server, which runs each statement.
 * Accounts belong to the whole server, thus the names are random, and the test does not run on another server without MYSQL_RUN_STATEMENTS=1.
 */
final class RowsetAgreementTest extends TestCase
{

    #[DataProviderExternal(RowsetTest::class, 'provideStatements')]
    public function testServerReturnsRowset(
        string $sql,
        bool $returnsRowset,
    ): void
    {
        self::assertSame($returnsRowset, self::hasRowsetOnServer($sql));
    }

    /**
     * The parser cannot know that the account exists.
     */
    public function testServerReturnsNoRowsetWhenAccountExists(): void
    {
        $sql = 'CREATE USER IF NOT EXISTS rowset_a IDENTIFIED BY RANDOM PASSWORD';

        self::assertTrue(TestParser::create()->parseSingleStatement($sql)->returnsRowset());
        self::assertFalse(self::hasRowsetOnServer($sql));
    }

    /**
     * Runs the statement with random names in place of the prefix `rowset_`.
     */
    private static function hasRowsetOnServer(string $sql): bool
    {
        if (getenv('MYSQL_DSN') !== false && getenv('MYSQL_RUN_STATEMENTS') !== '1') {
            self::markTestSkipped('The test creates accounts and tables on the server of MYSQL_DSN. Set MYSQL_RUN_STATEMENTS=1 to permit it.');
        }

        $pdo = new PDO(
            self::getEnv('MYSQL_DSN', 'mysql:host=127.0.0.1;port=33080;dbname=test;charset=utf8mb4'),
            self::getEnv('MYSQL_USER', 'root'),
            self::getEnv('MYSQL_PASSWORD', 'root'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $prefix = 'rowset_' . bin2hex(random_bytes(8)) . '_';

        try {
            $pdo->exec("CREATE USER {$prefix}a IDENTIFIED BY 'x', {$prefix}a2 IDENTIFIED BY 'x'");
            $pdo->exec("CREATE TABLE {$prefix}t (a INT) PARTITION BY RANGE (a) (PARTITION p0 VALUES LESS THAN (10), PARTITION p1 VALUES LESS THAN MAXVALUE)");

            $statement = $pdo->query(str_replace('rowset_', $prefix, $sql));
            self::assertInstanceOf(PDOStatement::class, $statement);
            $hasRowset = $statement->columnCount() > 0;
            $statement->closeCursor();

            return $hasRowset;
        } finally {
            $pdo->exec("DROP USER IF EXISTS {$prefix}a, {$prefix}a2, {$prefix}b, {$prefix}c");
            $pdo->exec("DROP TABLE IF EXISTS {$prefix}t");
        }
    }

    private static function getEnv(
        string $name,
        string $default,
    ): string
    {
        $value = getenv($name);

        return $value === false ? $default : $value;
    }

}
