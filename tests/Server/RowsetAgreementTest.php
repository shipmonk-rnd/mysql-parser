<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParserTests\Ast\RowsetTest;
use function getenv;

/**
 * Checks Statement::returnsRowset() against the server, which runs each statement. Needs the same server as ServerAgreementTest.
 */
final class RowsetAgreementTest extends TestCase
{

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO(
            self::getEnv('MYSQL_DSN', 'mysql:host=127.0.0.1;port=33080;dbname=test;charset=utf8mb4'),
            self::getEnv('MYSQL_USER', 'root'),
            self::getEnv('MYSQL_PASSWORD', 'root'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->dropObjects();
        $this->pdo->exec("CREATE USER rowset_a IDENTIFIED BY 'x'");
        $this->pdo->exec('CREATE TABLE rowset_t (a INT) PARTITION BY RANGE (a) (PARTITION p0 VALUES LESS THAN (10), PARTITION p1 VALUES LESS THAN MAXVALUE)');
    }

    protected function tearDown(): void
    {
        $this->dropObjects();
    }

    #[DataProviderExternal(RowsetTest::class, 'provideStatements')]
    public function testServerReturnsRowset(
        string $sql,
        bool $returnsRowset,
    ): void
    {
        $statement = $this->pdo->query($sql);
        self::assertInstanceOf(PDOStatement::class, $statement);
        $hasRowset = $statement->columnCount() > 0;
        $statement->closeCursor();

        self::assertSame($returnsRowset, $hasRowset);
    }

    private function dropObjects(): void
    {
        $this->pdo->exec('DROP USER IF EXISTS rowset_a, rowset_b, rowset_c');
        $this->pdo->exec('DROP TABLE IF EXISTS rowset_t');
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
