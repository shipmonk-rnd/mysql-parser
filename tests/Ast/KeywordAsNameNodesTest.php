<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\KeywordFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\QuantifiedSubquery;
use ShipMonk\MySqlParser\Ast\Expression\SubqueryQuantifier;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperator;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\CommonTableExpression;
use ShipMonk\MySqlParser\Ast\Query\DerivedTable;
use ShipMonk\MySqlParser\Ast\Query\JsonNestedPath;
use ShipMonk\MySqlParser\Ast\Query\JsonOrdinalityColumn;
use ShipMonk\MySqlParser\Ast\Query\JsonPathColumn;
use ShipMonk\MySqlParser\Ast\Query\SelectItem;
use ShipMonk\MySqlParserTests\TestParser;

/**
 * Nodes for words, numbers and operators that the server reads by the token next to them
 */
final class KeywordAsNameNodesTest extends TestCase
{

    #[DataProvider('provideQuantifiers')]
    public function testQuantifier(
        string $sql,
        SubqueryQuantifier $quantifier,
    ): void
    {
        $subquery = self::findOne("SELECT 1 = {$sql}", QuantifiedSubquery::class);

        self::assertSame($quantifier, $subquery->quantifier);
        self::assertSame($sql, $subquery->getSql());
    }

    /**
     * @return iterable<array{string, SubqueryQuantifier}>
     */
    public static function provideQuantifiers(): iterable
    {
        yield ['ANY (SELECT 1)', SubqueryQuantifier::Any];
        yield ['some(SELECT 1)', SubqueryQuantifier::Any];
        yield ['ALL (SELECT 1)', SubqueryQuantifier::All];
    }

    public function testQuantifierWordAsColumn(): void
    {
        self::assertSame(['some'], self::findOne('SELECT 1 = some', Identifier::class)->parts);
        self::assertSame(['Any'], self::findOne('SELECT 1 > Any + 1', Identifier::class)->parts);
        self::assertSame(['any', 'a'], self::findOne('SELECT 1 = any.a', Identifier::class)->parts);
    }

    public function testIntervalUnitAsAlias(): void
    {
        $item = self::findOne('SELECT INTERVAL(1, 2) DAY', SelectItem::class);

        self::assertSame('DAY', $item->alias);
        self::assertInstanceOf(KeywordFunctionCall::class, $item->expression);
        self::assertSame('INTERVAL', $item->expression->name);
        self::assertSame('INTERVAL(1, 2)', $item->expression->getSql());
        self::assertCount(2, $item->expression->arguments);
    }

    public function testNestedAsColumnName(): void
    {
        $sql = "SELECT * FROM JSON_TABLE('[1]', '$[*]' COLUMNS (nested INT PATH '$', NESTED PATH '$.a' COLUMNS (Nested FOR ORDINALITY))) t";

        self::assertSame('nested', self::findOne($sql, JsonPathColumn::class)->name);
        self::assertSame('Nested', self::findOne($sql, JsonOrdinalityColumn::class)->name);
        self::assertSame('$.a', self::findOne($sql, JsonNestedPath::class)->path->value);
    }

    public function testOtherNames(): void
    {
        self::assertSame('rollup', self::findOne('WITH RECURSIVE rollup AS (SELECT 1) SELECT 1', CommonTableExpression::class)->name);
        $table = self::findOne('SELECT * FROM (SELECT 1) st_collect(a)', DerivedTable::class);
        self::assertSame('st_collect', $table->alias);
        self::assertSame(['a'], $table->columns);
    }

    public function testLargeIntegerIsDecimal(): void
    {
        foreach (['18446744073709551615' => LiteralType::Integer, '18446744073709551616' => LiteralType::Decimal, '1.5' => LiteralType::Decimal] as $number => $type) {
            $literal = self::findOne("SELECT {$number}", Literal::class);

            self::assertSame($type, $literal->type);
            self::assertSame((string) $number, $literal->value);
        }
    }

    public function testJoinedNegationOperators(): void
    {
        foreach (['!!a', '!<a', '!>a', '!a'] as $sql) {
            $negation = self::findOne("SELECT {$sql}", UnaryOperation::class);

            self::assertSame(UnaryOperator::LogicalNot, $negation->operator);
            self::assertSame($sql, $negation->getSql());
            self::assertSame('a', $negation->operand->getSql());
        }

        self::assertCount(2, TestParser::create()->parseSingleStatement('SELECT !!!a')->find(UnaryOperation::class));
    }

    public function testDateAdditionRange(): void
    {
        $addition = self::findOne('SELECT 2, INTERVAL 1 DAY + a IS NULL', BinaryOperation::class);

        self::assertSame('INTERVAL 1 DAY + a IS NULL', $addition->getSql());
        self::assertSame('INTERVAL 1 DAY', $addition->left->getSql());
        self::assertSame('a IS NULL', $addition->right->getSql());
    }

    /**
     * @param class-string<T> $class
     * @return T
     *
     * @template T of Node
     */
    private static function findOne(
        string $sql,
        string $class,
    ): Node
    {
        $nodes = TestParser::create()->parseSingleStatement($sql)->find($class);
        self::assertCount(1, $nodes);

        return $nodes[0];
    }

}
