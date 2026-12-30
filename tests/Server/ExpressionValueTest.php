<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParserTests\Ast\ExpressionGroupingTest;
use function getenv;

/**
 * The value of an expression is the value of its text with parentheses around each operation of the tree.
 */
final class ExpressionValueTest extends TestCase
{

    #[DataProviderExternal(ExpressionGroupingTest::class, 'provideGroupings')]
    public function testServerGroupsExpressionAsParser(
        string $expression,
        string $grouping,
        string $otherGrouping,
    ): void
    {
        $pdo = self::createPdo();
        $result = self::evaluate($pdo, $expression);

        self::assertSame($result, self::evaluate($pdo, $grouping));
        self::assertNotSame($result, self::evaluate($pdo, $otherGrouping));
    }

    private static function createPdo(): PDO
    {
        $pdo = new PDO(
            self::getEnv('MYSQL_DSN', 'mysql:host=127.0.0.1;port=33080;dbname=test;charset=utf8mb4'),
            self::getEnv('MYSQL_USER', 'root'),
            self::getEnv('MYSQL_PASSWORD', 'root'),
            [
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ],
        );
        $pdo->exec("SET SESSION sql_mode = ''");

        return $pdo;
    }

    private static function getEnv(
        string $name,
        string $default,
    ): string
    {
        $value = getenv($name);

        return $value === false ? $default : $value;
    }

    /**
     * @return array{mixed, mixed} the value and the error code of the server
     */
    private static function evaluate(
        PDO $pdo,
        string $expression,
    ): array
    {
        try {
            $statement = $pdo->query("SELECT {$expression}");
            self::assertInstanceOf(PDOStatement::class, $statement);

            return [$statement->fetchColumn(), null];
        } catch (PDOException $e) {
            return [null, $e->errorInfo[1] ?? null];
        }
    }

}
