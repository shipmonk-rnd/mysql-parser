<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Expression\AggregateFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\AliasedArgument;
use ShipMonk\MySqlParser\Ast\Expression\CastExpression;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\FunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\GroupConcatExpression;
use ShipMonk\MySqlParser\Ast\Expression\KeywordFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Expression\PlainFunctionCall;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParserTests\TestParser;
use UnitEnum;
use function array_filter;
use function array_map;
use function array_values;
use function count;
use function implode;
use function is_array;
use function is_subclass_of;
use function usort;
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
        yield ['COUNT(*)', 'PlainAggregateFunctionCall(AggregateFunction::Count, false, [*], NULL)'];
        yield ['count(ALL a)', 'PlainAggregateFunctionCall(AggregateFunction::Count, false, [a], NULL)'];
        yield ['COUNT(DISTINCT a, b)', 'PlainAggregateFunctionCall(AggregateFunction::Count, true, [a, b], NULL)'];
        yield ['SUM(DISTINCT a) OVER w', "PlainAggregateFunctionCall(AggregateFunction::Sum, true, [a], 'w')"];
        yield ['MAX(a) OVER (w)', 'PlainAggregateFunctionCall(AggregateFunction::Max, false, [a], (w))'];
        yield ['JSON_OBJECTAGG(a, b)', 'PlainAggregateFunctionCall(AggregateFunction::JsonObjectAgg, false, [a, b], NULL)'];

        yield ['GROUP_CONCAT(a)', "GroupConcatExpression('GROUP_CONCAT', false, [a], NULL, [], NULL)"];
        yield ["GROUP_CONCAT(DISTINCT a, b ORDER BY c DESC, d SEPARATOR ';') OVER w", "GroupConcatExpression('GROUP_CONCAT', true, [a, b], 'w', [c DESC, d], ';')"];
        yield ['GROUP_CONCAT(a SEPARATOR 0x2C)', "GroupConcatExpression('GROUP_CONCAT', false, [a], NULL, [], 0x2C)"];

        yield ['ROW_NUMBER() OVER w', "WindowFunctionCall(WindowFunction::RowNumber, [], NULL, NULL, 'w')"];
        yield ['LAG(a, 2, b) IGNORE NULLS OVER (w)', 'WindowFunctionCall(WindowFunction::Lag, [a, 2, b], NULL, NullTreatment::Ignore, (w))'];
        yield ['NTH_VALUE(a, 2) FROM LAST RESPECT NULLS OVER w', "WindowFunctionCall(WindowFunction::NthValue, [a, 2], NthValueOrigin::Last, NullTreatment::Respect, 'w')"];

        yield ['CAST(a AS CHAR(5) CHARACTER SET latin1)', "CastExpression('CAST', a, DataType('CHAR', ['5'], [], [], 'latin1'), false)"];
        yield ['CAST(a AS unsigned integer ARRAY)', "CastExpression('CAST', a, DataType('UNSIGNED', [], [], [], NULL), true)"];
        yield ['CAST(a AS DECIMAL(10, 2))', "CastExpression('CAST', a, DataType('DECIMAL', ['10', '2'], [], [], NULL), false)"];
        yield ['CAST(a AS DECIMAL(10.5))', "CastExpression('CAST', a, DataType('DECIMAL', ['10.5'], [], [], NULL), false)"];
        yield ['CAST(a AS DECIMAL)', "CastExpression('CAST', a, DataType('DECIMAL', [], [], [], NULL), false)"];
        yield ['CAST(a AS DOUBLE PRECISION)', "CastExpression('CAST', a, DataType('DOUBLE PRECISION', [], [], [], NULL), false)"];
        yield ['CAST(a AS NATIONAL CHAR(5))', "CastExpression('CAST', a, DataType('NATIONAL CHAR', ['5'], [], [], NULL), false)"];
        yield ["CAST(a AT TIME ZONE '+02:00' AS DATETIME(3))", "CastExpression('CAST', AtTimeZoneExpression(a, '+02:00'), DataType('DATETIME', ['3'], [], [], NULL), false)"];
        yield ["CAST(a AT TIME ZONE INTERVAL '+02:00' AS DATETIME)", "CastExpression('CAST', AtTimeZoneExpression(a, '+02:00'), DataType('DATETIME', [], [], [], NULL), false)"];
        yield ['CAST(a AT LOCAL AS DATE)', "CastExpression('CAST', AtTimeZoneExpression(a, NULL), DataType('DATE', [], [], [], NULL), false)"];
        yield ['CONVERT(a, TIME(2))', "CastExpression('CONVERT', a, DataType('TIME', ['2'], [], [], NULL), false)"];
        yield ['CONVERT(a USING utf8mb4)', "ConvertUsingExpression('CONVERT', a, 'utf8mb4')"];
        yield ['CHAR(77, 121 USING ascii)', "CharExpression('CHAR', [77, 121], 'ascii')"];
        yield ['CHAR(77)', "CharExpression('CHAR', [77], NULL)"];

        yield ['EXTRACT(DAY_HOUR FROM a)', "ExtractExpression('EXTRACT', IntervalUnit::DayHour, a)"];
        yield ['TIMESTAMPADD(MONTH, 2, a)', "TimestampAddExpression('TIMESTAMPADD', IntervalUnit::Month, 2, a)"];
        yield ['TIMESTAMPDIFF(SQL_TSI_DAY, a, b)', "TimestampDiffExpression('TIMESTAMPDIFF', IntervalUnit::Day, a, b)"];
        yield ["GET_FORMAT(TIMESTAMP, 'ISO')", "GetFormatExpression('GET_FORMAT', GetFormatType::Datetime, 'ISO')"];
        yield ["GET_FORMAT(TIME, 'USA')", "GetFormatExpression('GET_FORMAT', GetFormatType::Time, 'USA')"];
        yield ["GET_FORMAT(DATE, 'EUR')", "GetFormatExpression('GET_FORMAT', GetFormatType::Date, 'EUR')"];

        yield ['TRIM(a)', "TrimExpression('TRIM', NULL, NULL, a)"];
        yield ["TRIM('x' FROM a)", "TrimExpression('TRIM', NULL, 'x', a)"];
        yield ['TRIM(LEADING FROM a)', "TrimExpression('TRIM', TrimDirection::Leading, NULL, a)"];
        yield ["TRIM(TRAILING 'x' FROM a)", "TrimExpression('TRIM', TrimDirection::Trailing, 'x', a)"];
        yield ["TRIM(BOTH 'x' FROM a)", "TrimExpression('TRIM', TrimDirection::Both, 'x', a)"];

        yield ['WEIGHT_STRING(a)', "WeightStringExpression('WEIGHT_STRING', a, NULL, NULL)"];
        yield ['WEIGHT_STRING(a AS BINARY(4))', "WeightStringExpression('WEIGHT_STRING', a, DataType('BINARY', ['4'], [], [], NULL), NULL)"];
        yield ['WEIGHT_STRING(a AS CHAR(0x10))', "WeightStringExpression('WEIGHT_STRING', a, DataType('CHAR', ['0x10'], [], [], NULL), NULL)"];
        yield ['WEIGHT_STRING(a, 1, 2, 0x40)', "WeightStringExpression('WEIGHT_STRING', a, NULL, ['1', '2', '0x40'])"];

        yield ['NTH_VALUE(a, 2) FROM FIRST OVER w', "WindowFunctionCall(WindowFunction::NthValue, [a, 2], NthValueOrigin::First, NULL, 'w')"];
        yield ["JSON_VALUE(a, '$.x' NULL ON ERROR)", "JsonValueExpression('JSON_VALUE', a, '$.x', NULL, NULL, JsonFallback(JsonFallbackKind::Null, NULL))"];
        yield ["JSON_VALUE(a, '$.x')", "JsonValueExpression('JSON_VALUE', a, '$.x', NULL, NULL, NULL)"];
        yield [
            "JSON_VALUE(a, '$.x' RETURNING DATE DEFAULT '2026-01-01' ON EMPTY ERROR ON ERROR)",
            "JsonValueExpression('JSON_VALUE', a, '$.x', DataType('DATE', [], [], [], NULL), JsonFallback(JsonFallbackKind::Default, '2026-01-01'), JsonFallback(JsonFallbackKind::Error, NULL))",
        ];

        yield ["my_udf(a AS x, b 'y', c)", "NamedFunctionCall('my_udf', [AliasedArgument(a, 'x'), AliasedArgument(b, 'y'), c], NULL)"];
        yield ['s.My_Func(a)', "NamedFunctionCall('My_Func', [a], 's')"];
        yield ['schema()', "KeywordFunctionCall('schema', [])"];
        yield ['Substr(a, 2)', "KeywordFunctionCall('Substr', [a, 2])"];
        yield ['interval(1, 2)', "KeywordFunctionCall('interval', [1, 2])"];
        yield ['Default(a)', "KeywordFunctionCall('Default', [a])"];
        yield ['NOW()', "KeywordFunctionCall('NOW', [])"];
        yield ['CURDATE()', "KeywordFunctionCall('CURDATE', [])"];
        yield ['DATE_ADD(a, INTERVAL 2 MONTH)', "KeywordFunctionCall('DATE_ADD', [a, IntervalExpression(2, IntervalUnit::Month)])"];
        yield ['SUBDATE(a, INTERVAL 2 MONTH)', "KeywordFunctionCall('SUBDATE', [a, IntervalExpression(2, IntervalUnit::Month)])"];
        yield ['ADDDATE(a, 2)', "KeywordFunctionCall('ADDDATE', [a, 2])"];
        yield ['ADDDATE(a, INTERVAL(1, 2) + 3)', "KeywordFunctionCall('ADDDATE', [a, BinaryOperation(KeywordFunctionCall('INTERVAL', [1, 2]), BinaryOperator::Plus, 3, '+')])"];
        yield ['ADDDATE(a, INTERVAL 1 YEAR + 3)', "KeywordFunctionCall('ADDDATE', [a, BinaryOperation(IntervalExpression(1, IntervalUnit::Year), BinaryOperator::Plus, 3, '+')])"];
        yield ['`Default`(a)', "NamedFunctionCall('Default', [a], NULL)"];
        yield ['`VALUES`(a)', "NamedFunctionCall('VALUES', [a], NULL)"];
        yield ['VALUES(a)', "KeywordFunctionCall('VALUES', [a])"];
        yield ['NOW ()', "NamedFunctionCall('NOW', [], NULL)"];
        yield ['CONCAT(a)', "NamedFunctionCall('CONCAT', [a], NULL)"];
        yield ['COUNT (a)', "NamedFunctionCall('COUNT', [a], NULL)"];
        yield ['s.count(a)', "NamedFunctionCall('count', [a], 's')"];
        yield ['`My Func`(a)', "NamedFunctionCall('My Func', [a], NULL)"];
        yield ['localtime(3)', "KeywordFunctionCall('localtime', [3])"];
        yield ['utc_date', "KeywordFunctionCall('utc_date', [])"];
        yield ['s.f(a)', "NamedFunctionCall('f', [a], 's')"];
        yield ['SUBSTRING(a FROM 2 FOR 3)', "KeywordFunctionCall('SUBSTRING', [a, 2, 3])"];
        yield ["POSITION('x' IN a)", "KeywordFunctionCall('POSITION', ['x', a])"];
    }

    public function testEveryCallIsFoundByItsParentClass(): void
    {
        $statement = TestParser::create()->parseSingleStatement(
            "SELECT COUNT(*), GROUP_CONCAT(a), LAG(a) OVER w, CAST(a AS CHAR), CONVERT(a, CHAR), CONVERT(a USING ascii), CHAR(65), EXTRACT(DAY FROM a),
            TIMESTAMPADD(DAY, 1, a), TIMESTAMPDIFF(DAY, a, b), TRIM(a), GET_FORMAT(DATE, 'EUR'), WEIGHT_STRING(a), JSON_VALUE(a, '$'), ltrim(a), s.f(a), NOW(), CURRENT_DATE FROM t WINDOW w AS ()",
        );

        self::assertSame(
            [
                'COUNT', 'GROUP_CONCAT', 'LAG', 'CAST', 'CONVERT', 'CONVERT', 'CHAR', 'EXTRACT',
                'TIMESTAMPADD', 'TIMESTAMPDIFF', 'TRIM', 'GET_FORMAT', 'WEIGHT_STRING', 'JSON_VALUE', 'LTRIM', 'F', 'NOW', 'CURRENT_DATE',
            ],
            array_map(static fn (FunctionCall $call): string => $call->name, $statement->find(FunctionCall::class)),
        );
        self::assertCount(2, $statement->find(AggregateFunctionCall::class));
    }

    public function testNameIsWrittenNameInUpperCase(): void
    {
        foreach (['localtime(3)' => 'LOCALTIME', 'Substr(a, 2)' => 'SUBSTR', 's.My_Func(a)' => 'MY_FUNC', 'utc_date' => 'UTC_DATE'] as $sql => $name) {
            $call = self::parseExpression($sql);
            self::assertInstanceOf(FunctionCall::class, $call);
            self::assertSame($name, $call->name);
        }

        $statement = TestParser::create()->parseSingleStatement('CREATE TABLE t (a DATETIME(3) DEFAULT LocalTime(3) ON UPDATE Now(3))');
        self::assertSame(['LOCALTIME', 'NOW'], array_map(static fn (FunctionCall $call): string => $call->name, $statement->find(FunctionCall::class)));
    }

    public function testDefaultCurrentTimestampIsKeywordCall(): void
    {
        foreach (['CURRENT_TIMESTAMP' => 'CURRENT_TIMESTAMP', 'NOW()' => 'NOW', 'LocalTime(3)' => 'LOCALTIME'] as $sql => $name) {
            $calls = TestParser::create()->parseSingleStatement("CREATE TABLE t (a DATETIME DEFAULT {$sql} ON UPDATE {$sql})")->find(PlainFunctionCall::class);

            self::assertCount(2, $calls);
            foreach ($calls as $call) {
                self::assertInstanceOf(KeywordFunctionCall::class, $call);
                self::assertSame($name, $call->name);
                self::assertSame($sql, $call->getSql());
            }
        }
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
        self::assertSame('f(? x)', $expression->find(PlainFunctionCall::class)[0]->getSql());
        self::assertCount(1, $expression->find(DataType::class));
    }

    private static function parseExpression(string $sql): Expression
    {
        $statement = TestParser::create()->parseSingleStatement("SELECT {$sql} FROM t WINDOW w AS ()");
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
        $properties = array_values(array_filter(
            $class->getProperties(ReflectionProperty::IS_PUBLIC),
            static fn (ReflectionProperty $property): bool => $property->name !== 'name' || !$value instanceof FunctionCall || $value instanceof GroupConcatExpression || !($class->hasProperty('function') || $class->hasProperty('writtenName')),
        ));
        // the properties of a parent class come first, as in the constructor of most nodes
        usort($properties, static fn (ReflectionProperty $a, ReflectionProperty $b): int => is_subclass_of($b->class, $a->class) ? -1 : (is_subclass_of($a->class, $b->class) ? 1 : 0));
        if (count($properties) < 2 || $name === 'Literal' || $name === 'OrderByItem' || $name === 'WindowSpecification') {
            return $value->getSql();
        }

        usort($properties, static fn (ReflectionProperty $a, ReflectionProperty $b): int => (int) ($b->name === 'function') <=> (int) ($a->name === 'function'));

        return $name . '(' . implode(', ', array_map(static fn (ReflectionProperty $property): string => self::describe($property->getValue($value)), $properties)) . ')';
    }

}
