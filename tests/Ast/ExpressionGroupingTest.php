<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParserTests\ExpressionGrouping;
use ShipMonk\MySqlParserTests\TestParser;

/**
 * Trees of expressions where a close reading of the grammar decides the grouping. ExpressionValueTest checks them with the server.
 */
final class ExpressionGroupingTest extends TestCase
{

    #[DataProvider('provideGroupings')]
    public function testGrouping(
        string $expression,
        string $grouping,
        string $otherGrouping,
    ): void
    {
        self::assertSame($grouping, ExpressionGrouping::group(self::parseExpression($expression)));
        self::assertNotSame($grouping, $otherGrouping);
    }

    /**
     * @return iterable<string, array{string, string, string}> expression, its grouping, and another grouping that has another value
     */
    public static function provideGroupings(): iterable
    {
        yield 'two ! without a space are one' => ['!!3', '(! 3)', '(! (! 3))'];
        yield 'two ! with a space' => ['! !3', '(! (! 3))', '(! 3)'];
        yield 'three !' => ['!!!3', '(! (! 3))', '(! 3)'];
        yield '! joins a > after it' => ['!>3 + 1', '((! 3) + 1)', '(! (3 + 1))'];
        yield 'INTERVAL function before *' => ['1 + INTERVAL(1, 1, 2) * 2', '(1 + (INTERVAL(1, 1, 2) * 2))', '((1 + INTERVAL(1, 1, 2)) * 2)'];
        yield 'INTERVAL function before ^' => ['10 - INTERVAL(1, 1) ^ 3', '(10 - (INTERVAL(1, 1) ^ 3))', '((10 - INTERVAL(1, 1)) ^ 3)'];
        yield 'comparison after a date interval' => ["INTERVAL 1 DAY + '2020-01-01' = '2020-01-02'", "(INTERVAL 1 DAY + ('2020-01-01' = '2020-01-02'))", "((INTERVAL 1 DAY + '2020-01-01') = '2020-01-02')"];
        yield 'arithmetic after a date interval' => ['INTERVAL 1 DAY + 20200101 + 1', '(INTERVAL 1 DAY + (20200101 + 1))', '((INTERVAL 1 DAY + 20200101) + 1)'];
        yield 'IS after a date interval' => ['INTERVAL 1 DAY + 20200101 IS NULL', '(INTERVAL 1 DAY + (20200101 IS NULL))', '((INTERVAL 1 DAY + 20200101) IS NULL)'];
        yield 'two IS after a date interval' => ['INTERVAL 1 DAY + 20200101 IS TRUE IS NOT TRUE', '((INTERVAL 1 DAY + (20200101 IS TRUE)) IS NOT TRUE)', '(INTERVAL 1 DAY + ((20200101 IS TRUE) IS NOT TRUE))'];
        yield 'NOT after a date interval' => ['INTERVAL 1 DAY + NOT 1 IS NULL', '(INTERVAL 1 DAY + (NOT (1 IS NULL)))', '((INTERVAL 1 DAY + (NOT 1)) IS NULL)'];
        yield 'AND after a date interval' => ['INTERVAL 1 DAY + 20200101 AND 1', '((INTERVAL 1 DAY + 20200101) AND 1)', '(INTERVAL 1 DAY + (20200101 AND 1))'];
        yield 'operator before a date interval' => ['2 * INTERVAL 1 DAY + 20200101 + 1', '(2 * (INTERVAL 1 DAY + (20200101 + 1)))', '((2 * (INTERVAL 1 DAY + 20200101)) + 1)'];
        yield 'built-in function with a keyword name' => ['REPEAT(1, 2) + 1', '(REPEAT(1, 2) + 1)', '(`REPEAT`(1, 2) + 1)'];
        yield 'built-in function with another name' => ['CONCAT(1, 2) + 1', '(`CONCAT`(1, 2) + 1)', 'CONCAT(1, 2 + 1)'];
        yield 'names with quotes' => ["CONCAT('a' COLLATE 'utf8mb4_bin', 1) + 1", "(`CONCAT`(('a' COLLATE `utf8mb4_bin`), 1) + 1)", "'a'"];
        yield 'date interval before *' => ['2 * INTERVAL 1 DAY + 20200101', '(2 * (INTERVAL 1 DAY + 20200101))', '(2 * 20200101)'];
        yield 'date interval with parentheses' => ["'2020-01-01' + INTERVAL (1) DAY", "('2020-01-01' + INTERVAL (1) DAY)", "'2020-01-01'"];
        yield 'date interval that starts with parentheses' => ["'2020-01-01' + INTERVAL (1) + 1 DAY", "('2020-01-01' + INTERVAL ((1) + 1) DAY)", "('2020-01-01' + INTERVAL 1 DAY)"];
    }

    /**
     * The grouping of these expressions would be wrong text, thus the helper must not write it.
     */
    #[DataProvider('provideUnsupportedExpressions')]
    public function testUnsupportedExpressionIsNotGrouped(string $expression): void
    {
        $this->expectException(LogicException::class);

        ExpressionGrouping::group(self::parseExpression($expression));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideUnsupportedExpressions(): iterable
    {
        yield ["POSITION('x' IN 'ax')"];
        yield ["1 MEMBER OF ('[1, 2]')"];
        yield ['CAST(1 + 2 * 3 AS SIGNED)'];
        yield ['1 = ANY (SELECT 1)'];
    }

    private static function parseExpression(string $sql): Expression
    {
        $statement = TestParser::create()->parseSingleStatement("SELECT {$sql}");
        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertInstanceOf(SelectSpecification::class, $statement->query->body);
        self::assertCount(1, $statement->query->body->items);

        return $statement->query->body->items[0]->expression;
    }

}
