<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\Ast\ExpressionGroupingTest;
use ShipMonk\MySqlParserTests\ExpressionGrouping;
use ShipMonk\MySqlParserTests\TestParser;
use function count;
use function getenv;
use function mt_rand;
use function mt_srand;

/**
 * The value of an expression is the value of its text with parentheses around each operation of the tree.
 */
final class ExpressionValueTest extends TestCase
{

    private const ER_PARSE_ERROR = 1_064;

    private const GENERATED_EXPRESSIONS = 1_500;

    private const OPERANDS = ['0', '1', '2', '3', '10', '1.5', 'NULL', "'1'", "'a'", "'%'", '20200101', "'2020-01-31'", '(1 + 1)', '(2)', 'INTERVAL(1, 1, 2)', 'INTERVAL(2, 1)', 'CONCAT(1, 2)', 'IF(1, 2, 3)'];

    private const PREFIX_OPERATORS = ['NOT', 'NOT', '!', '!!', '! !', '-', '+', '~', 'BINARY'];

    private const BINARY_OPERATORS = [
        'OR', '||', 'XOR', 'AND', '&&', '=', '<=>', '<', '>', '<=', '>=', '<>', '!=', '>=!', '<=>!',
        '|', '&', '<<', '>>', '+', '-', '*', '/', '%', 'DIV', 'MOD', '^', 'LIKE', 'NOT LIKE', 'SOUNDS LIKE',
    ];

    private const SUFFIXES = ['IS NULL', 'IS NOT NULL', 'IS TRUE', 'IS NOT FALSE', 'IS UNKNOWN', 'IN (1, 2)', 'NOT IN (0, NULL)', 'COLLATE utf8mb4_bin', '+ INTERVAL 1 DAY', '- INTERVAL (2) MONTH'];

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

    public function testServerGroupsGeneratedExpressionAsParser(): void
    {
        mt_srand(1); // the same expressions in each run
        $pdo = self::createPdo();
        $parser = TestParser::create();
        $values = 0;
        $differences = [];

        for ($i = 0; $i < self::GENERATED_EXPRESSIONS; $i++) {
            $expression = self::generate(3);
            $result = self::evaluate($pdo, $expression);

            try {
                $statement = $parser->parseSingleStatement("SELECT {$expression}");
                self::assertInstanceOf(SelectStatement::class, $statement);
                self::assertInstanceOf(SelectSpecification::class, $statement->query->body);
                $grouping = ExpressionGrouping::group($statement->query->body->items[0]->expression);
                $groupingResult = self::evaluate($pdo, $grouping);
            } catch (SqlSyntaxException $e) {
                $grouping = $e->getMessage();
                $groupingResult = [null, self::ER_PARSE_ERROR];
            }

            if ($result !== $groupingResult) {
                $differences[] = "{$expression}\n    {$grouping}";
            }
            if ($result[1] === null) {
                $values++;
            }
        }

        self::assertGreaterThan(self::GENERATED_EXPRESSIONS / 2, $values);
        self::assertSame([], $differences);
    }

    /**
     * An expression with few parentheses, thus the precedence of the operators decides its value
     */
    private static function generate(int $depth): string
    {
        $kind = $depth === 0 ? 0 : mt_rand(0, 12);

        return match (true) {
            $kind < 2 => self::pick(self::OPERANDS),
            $kind < 4 => self::pick(self::PREFIX_OPERATORS) . ' ' . self::generate($depth - 1),
            $kind < 10 => self::generate($depth - 1) . ' ' . self::pick(self::BINARY_OPERATORS) . ' ' . self::generate($depth - 1),
            $kind < 11 => self::generate($depth - 1) . ' ' . self::pick(self::SUFFIXES),
            $kind < 12 => self::generate($depth - 1) . ' BETWEEN ' . self::generate($depth - 1) . ' AND ' . self::generate($depth - 1),
            default => 'INTERVAL ' . self::generate($depth - 1) . ' DAY + ' . self::generate($depth - 1),
        };
    }

    /**
     * @param non-empty-list<string> $texts
     */
    private static function pick(array $texts): string
    {
        return $texts[mt_rand(0, count($texts) - 1)];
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
