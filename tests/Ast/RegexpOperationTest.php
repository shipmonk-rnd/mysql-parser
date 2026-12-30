<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\IsOperation;
use ShipMonk\MySqlParser\Ast\Expression\RegexpOperation;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperation;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParserTests\TestParser;

final class RegexpOperationTest extends TestCase
{

    #[DataProvider('provideRegexpOperations')]
    public function testRegexpOperation(
        string $sql,
        bool $not,
        string $operand,
        string $pattern,
    ): void
    {
        $expression = self::parseExpression($sql);

        self::assertInstanceOf(RegexpOperation::class, $expression);
        self::assertSame($sql, $expression->getSql());
        self::assertSame($not, $expression->not);
        self::assertSame($operand, $expression->operand->getSql());
        self::assertSame($pattern, $expression->pattern->getSql());
        self::assertSame([$expression->operand, $expression->pattern], $expression->getChildren());
    }

    /**
     * @return iterable<array{string, bool, string, string}>
     */
    public static function provideRegexpOperations(): iterable
    {
        yield ["a REGEXP '^x'", false, 'a', "'^x'"];
        yield ["a NOT REGEXP '^x'", true, 'a', "'^x'"];
        yield ["a rlike '^x'", false, 'a', "'^x'"];
        yield ["a NOT RLIKE '^x'", true, 'a', "'^x'"];
        yield ['a + 1 NOT REGEXP b + 1', true, 'a + 1', 'b + 1'];
        yield ['a REGEXP b COLLATE utf8mb4_bin', false, 'a', 'b COLLATE utf8mb4_bin'];
    }

    public function testNotBeforeOperandNegatesWholeOperation(): void
    {
        $expression = self::parseExpression('NOT a REGEXP b');

        self::assertInstanceOf(UnaryOperation::class, $expression);
        self::assertInstanceOf(RegexpOperation::class, $expression->operand);
        self::assertFalse($expression->operand->not);
    }

    public function testExclamationMarkNegatesOnlyOperand(): void
    {
        $expression = self::parseExpression('! a REGEXP b');

        self::assertInstanceOf(RegexpOperation::class, $expression);
        self::assertFalse($expression->not);
        self::assertInstanceOf(UnaryOperation::class, $expression->operand);
        self::assertSame('! a', $expression->operand->getSql());
    }

    public function testOperationIsOperandOfComparisonAndIs(): void
    {
        $comparison = self::parseExpression('a NOT REGEXP b = 1');
        self::assertInstanceOf(BinaryOperation::class, $comparison);
        self::assertInstanceOf(RegexpOperation::class, $comparison->left);
        self::assertTrue($comparison->left->not);

        $is = self::parseExpression('a NOT REGEXP b IS TRUE');
        self::assertInstanceOf(IsOperation::class, $is);
        self::assertInstanceOf(RegexpOperation::class, $is->operand);
    }

    private static function parseExpression(string $sql): Expression
    {
        $statement = TestParser::create()->parseSingleStatement("SELECT {$sql} FROM t");
        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertInstanceOf(SelectSpecification::class, $statement->query->body);

        return $statement->query->body->items[0]->expression;
    }

}
