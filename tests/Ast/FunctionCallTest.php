<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use ShipMonk\MySqlParser\Ast\Ddl\DataType;
use ShipMonk\MySqlParser\Ast\Expression\AliasedArgument;
use ShipMonk\MySqlParser\Ast\Expression\CastExpression;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\FunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\GroupConcatExpression;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\MySqlParser;
use UnitEnum;
use function array_map;
use function count;
use function implode;
use function is_array;
use function var_export;

final class FunctionCallTest extends TestCase
{

    #[DataProvider('provideStructures')]
    public function testStructure(
        string $sql,
        string $expected,
    ): void
    {
        self::assertSame($expected, self::describe(self::parseExpression($sql)));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideStructures(): iterable
    {
        yield ['COUNT(*)', "AggregateFunctionCall('COUNT', false, [*], NULL)"];
        yield ['count(ALL a)', "AggregateFunctionCall('COUNT', false, [a], NULL)"];
        yield ['COUNT(DISTINCT a, b)', "AggregateFunctionCall('COUNT', true, [a, b], NULL)"];
        yield ['SUM(DISTINCT a) OVER w', "AggregateFunctionCall('SUM', true, [a], 'w')"];
        yield ['MAX(a) OVER (w)', "AggregateFunctionCall('MAX', false, [a], (w))"];
        yield ['JSON_OBJECTAGG(a, b)', "AggregateFunctionCall('JSON_OBJECTAGG', false, [a, b], NULL)"];

        yield ['GROUP_CONCAT(a)', 'GroupConcatExpression(false, [a], [], NULL, NULL)'];
        yield ["GROUP_CONCAT(DISTINCT a, b ORDER BY c DESC, d SEPARATOR ';') OVER w", "GroupConcatExpression(true, [a, b], [c DESC, d], ';', 'w')"];
        yield ['GROUP_CONCAT(a SEPARATOR 0x2C)', 'GroupConcatExpression(false, [a], [], 0x2C, NULL)'];

        yield ['ROW_NUMBER() OVER w', "WindowFunctionCall('ROW_NUMBER', [], NULL, NULL, 'w')"];
        yield ['LAG(a, 2, b) IGNORE NULLS OVER (w)', "WindowFunctionCall('LAG', [a, 2, b], NULL, NullTreatment::Ignore, (w))"];
        yield ['NTH_VALUE(a, 2) FROM LAST RESPECT NULLS OVER w', "WindowFunctionCall('NTH_VALUE', [a, 2], NthValueOrigin::Last, NullTreatment::Respect, 'w')"];

        yield ['CAST(a AS CHAR(5) CHARACTER SET latin1)', "CastExpression(a, DataType('CHAR', ['5'], [], [], 'latin1'), false)"];
        yield ['CAST(a AS unsigned integer ARRAY)', "CastExpression(a, DataType('UNSIGNED', [], [], [], NULL), true)"];
        yield ['CAST(a AS DECIMAL(10, 2))', "CastExpression(a, DataType('DECIMAL', ['10', '2'], [], [], NULL), false)"];
        yield ['CAST(a AS DOUBLE PRECISION)', "CastExpression(a, DataType('DOUBLE PRECISION', [], [], [], NULL), false)"];
        yield ['CAST(a AS NATIONAL CHAR(5))', "CastExpression(a, DataType('NATIONAL CHAR', ['5'], [], [], NULL), false)"];
        yield ["CAST(a AT TIME ZONE '+02:00' AS DATETIME(3))", "CastExpression(AtTimeZoneExpression(a, '+02:00'), DataType('DATETIME', ['3'], [], [], NULL), false)"];
        yield ['CAST(a AT LOCAL AS DATE)', "CastExpression(AtTimeZoneExpression(a, NULL), DataType('DATE', [], [], [], NULL), false)"];
        yield ['CONVERT(a, TIME(2))', "CastExpression(a, DataType('TIME', ['2'], [], [], NULL), false)"];
        yield ['CONVERT(a USING utf8mb4)', "ConvertUsingExpression(a, 'utf8mb4')"];
        yield ['CHAR(77, 121 USING ascii)', "CharExpression([77, 121], 'ascii')"];
        yield ['CHAR(77)', 'CharExpression([77], NULL)'];

        yield ['EXTRACT(DAY_HOUR FROM a)', 'ExtractExpression(IntervalUnit::DayHour, a)'];
        yield ['TIMESTAMPADD(MONTH, 2, a)', 'TimestampAddExpression(IntervalUnit::Month, 2, a)'];
        yield ['TIMESTAMPDIFF(SQL_TSI_DAY, a, b)', 'TimestampDiffExpression(IntervalUnit::Day, a, b)'];
        yield ["GET_FORMAT(TIMESTAMP, 'ISO')", "GetFormatExpression(GetFormatType::Datetime, 'ISO')"];
        yield ["GET_FORMAT(DATE, 'EUR')", "GetFormatExpression(GetFormatType::Date, 'EUR')"];

        yield ['TRIM(a)', 'TrimExpression(NULL, NULL, a)'];
        yield ["TRIM('x' FROM a)", "TrimExpression(NULL, 'x', a)"];
        yield ['TRIM(LEADING FROM a)', 'TrimExpression(TrimDirection::Leading, NULL, a)'];
        yield ["TRIM(BOTH 'x' FROM a)", "TrimExpression(TrimDirection::Both, 'x', a)"];

        yield ['WEIGHT_STRING(a)', 'WeightStringExpression(a, NULL, [])'];
        yield ['WEIGHT_STRING(a AS BINARY(4))', "WeightStringExpression(a, DataType('BINARY', ['4'], [], [], NULL), [])"];
        yield ['WEIGHT_STRING(a, 1, 2, 0x40)', "WeightStringExpression(a, NULL, ['1', '2', '0x40'])"];

        yield ["JSON_VALUE(a, '$.x')", "JsonValueExpression(a, '$.x', NULL, NULL, NULL)"];
        yield [
            "JSON_VALUE(a, '$.x' RETURNING DATE DEFAULT '2026-01-01' ON EMPTY ERROR ON ERROR)",
            "JsonValueExpression(a, '$.x', DataType('DATE', [], [], [], NULL), JsonFallback(JsonFallbackKind::Default, '2026-01-01'), JsonFallback(JsonFallbackKind::Error, NULL))",
        ];

        yield ["my_udf(a AS x, b 'y', c)", "FunctionCall('MY_UDF', [AliasedArgument(a, 'x'), AliasedArgument(b, 'y'), c], NULL)"];
        yield ['s.f(a)', "FunctionCall('F', [a], 's')"];
        yield ['SUBSTRING(a FROM 2 FOR 3)', "FunctionCall('SUBSTRING', [a, 2, 3], NULL)"];
        yield ["POSITION('x' IN a)", "FunctionCall('POSITION', ['x', a], NULL)"];
    }

    public function testCastToUnsignedIsUnsigned(): void
    {
        $unsigned = self::parseExpression('CAST(a AS UNSIGNED)');
        $signed = self::parseExpression('CAST(a AS SIGNED INTEGER)');

        self::assertInstanceOf(CastExpression::class, $unsigned);
        self::assertInstanceOf(CastExpression::class, $signed);
        self::assertTrue($unsigned->type->isUnsigned());
        self::assertFalse($signed->type->isUnsigned());
        self::assertSame('SIGNED INTEGER', $signed->type->getSql());
    }

    public function testNodesInsideFunctionsAreFound(): void
    {
        $expression = self::parseExpression('GROUP_CONCAT(f(? x), CAST(? AS CHAR) ORDER BY TRIM(? FROM a), EXTRACT(DAY FROM ?))');

        self::assertInstanceOf(GroupConcatExpression::class, $expression);
        self::assertCount(4, $expression->find(Placeholder::class));
        self::assertSame('? x', $expression->find(AliasedArgument::class)[0]->getSql());
        self::assertSame('f(? x)', $expression->find(FunctionCall::class)[0]->getSql());
        self::assertCount(1, $expression->find(DataType::class));
    }

    private static function parseExpression(string $sql): Expression
    {
        $statement = (new MySqlParser())->parseSingleStatement("SELECT {$sql} FROM t WINDOW w AS ()");
        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertInstanceOf(SelectSpecification::class, $statement->query->body);

        $expression = $statement->query->body->items[0]->expression;
        self::assertSame($sql, $expression->getSql());

        return $expression;
    }

    /**
     * Class name and public properties. A node without other nodes of this test is its source text.
     */
    private static function describe(mixed $value): string
    {
        if (is_array($value)) {
            return '[' . implode(', ', array_map(self::describe(...), $value)) . ']';
        }
        if ($value instanceof UnitEnum) {
            return (new ReflectionClass($value))->getShortName() . "::{$value->name}";
        }
        if (!$value instanceof Node) {
            return var_export($value, true);
        }

        $class = new ReflectionClass($value);
        $name = $class->getShortName();
        $properties = $class->getProperties(ReflectionProperty::IS_PUBLIC);
        if (count($properties) < 2 || $name === 'Literal' || $name === 'OrderByItem' || $name === 'WindowSpecification') {
            return $value->getSql();
        }

        return $name . '(' . implode(', ', array_map(static fn (ReflectionProperty $property): string => self::describe($property->getValue($value)), $properties)) . ')';
    }

}
