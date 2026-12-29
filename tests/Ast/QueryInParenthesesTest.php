<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\CommonTableExpression;
use ShipMonk\MySqlParser\Ast\Query\DerivedTable;
use ShipMonk\MySqlParser\Ast\Query\ExplicitTable;
use ShipMonk\MySqlParser\Ast\Query\ParenthesizedQuery;
use ShipMonk\MySqlParser\Ast\Query\QueryBody;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Query\SetOperation;
use ShipMonk\MySqlParser\Ast\Query\TableValueConstructor;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;
use function strlen;
use function substr;

final class QueryInParenthesesTest extends TestCase
{

    /**
     * @param class-string<QueryBody> $bodyClass
     */
    #[DataProvider('provideQueries')]
    public function testCommonTableExpressionHoldsQuery(
        string $query,
        string $bodyClass,
    ): void
    {
        $sql = "WITH c (x) AS ({$query}) SELECT * FROM c";
        $expression = self::findOne($sql, CommonTableExpression::class);

        self::assertSame("c (x) AS ({$query})", $expression->getSql());
        self::assertSame([$expression->query], $expression->getChildren());
        self::assertQuery($sql, $query, $bodyClass, $expression->query);
    }

    /**
     * @param class-string<QueryBody> $bodyClass
     */
    #[DataProvider('provideQueries')]
    public function testDerivedTableHoldsQuery(
        string $query,
        string $bodyClass,
    ): void
    {
        foreach (["({$query}) AS d (x)" => false, "LATERAL ({$query}) AS d (x)" => true] as $derivedTable => $isLateral) {
            $sql = "SELECT * FROM t, {$derivedTable}";
            $table = self::findOne($sql, DerivedTable::class);

            self::assertSame($derivedTable, $table->getSql());
            self::assertSame($isLateral, $table->lateral);
            self::assertSame([$table->query], $table->getChildren());
            self::assertQuery($sql, $query, $bodyClass, $table->query);
        }
    }

    /**
     * @return iterable<array{string, class-string<QueryBody>}>
     */
    public static function provideQueries(): iterable
    {
        yield ['SELECT 1', SelectSpecification::class];
        yield ['TABLE u', ExplicitTable::class];
        yield ['VALUES ROW(1)', TableValueConstructor::class];
        yield ['(SELECT 1) UNION (SELECT 2)', SetOperation::class];
        yield ['(SELECT 1)', ParenthesizedQuery::class];
        yield ['(TABLE u)', ParenthesizedQuery::class];
        yield ['(VALUES ROW(1))', ParenthesizedQuery::class];
        yield ['((SELECT 1) LIMIT 1)', ParenthesizedQuery::class];
    }

    public function testMoreParenthesesAreParenthesizedQueries(): void
    {
        $outer = self::findOne('SELECT * FROM (((SELECT 1) LIMIT 1)) AS d', DerivedTable::class)->query;
        self::assertNull($outer->limit);
        self::assertInstanceOf(ParenthesizedQuery::class, $outer->body);

        $middle = $outer->body->query;
        self::assertSame('(SELECT 1) LIMIT 1', $middle->getSql());
        self::assertSame('LIMIT 1', $middle->limit?->getSql());
        self::assertInstanceOf(ParenthesizedQuery::class, $middle->body);
        self::assertSame('SELECT 1', $middle->body->query->getSql());
    }

    public function testCommentNextToParenthesisIsNotInQuery(): void
    {
        $table = self::findOne('SELECT * FROM ( /* a */ SELECT /* b */ 1 /* c */ ) AS d', DerivedTable::class);

        self::assertSame('( /* a */ SELECT /* b */ 1 /* c */ ) AS d', $table->getSql());
        self::assertSame('SELECT /* b */ 1', $table->query->getSql());
    }

    public function testDerivedTableInJoinInParentheses(): void
    {
        $table = self::findOne('SELECT * FROM ((SELECT 1) AS a JOIN b)', DerivedTable::class);

        self::assertSame('(SELECT 1) AS a', $table->getSql());
        self::assertSame('SELECT 1', $table->query->getSql());
    }

    public function testFindSubqueryReturnsOnlyExpressions(): void
    {
        $statement = TestParser::create()->parseSingleStatement(
            'WITH c AS (SELECT 1) SELECT (SELECT 2) FROM c, (SELECT 3) AS d, LATERAL (SELECT 4) AS e'
            . ' WHERE EXISTS (SELECT 5) AND a IN (SELECT 6) AND a > ALL (SELECT 7)',
        );

        self::assertSame(
            ['(SELECT 2)', '(SELECT 5)', '(SELECT 6)', '(SELECT 7)'],
            array_map(static fn (Subquery $subquery): string => $subquery->getSql(), $statement->find(Subquery::class)),
        );
    }

    /**
     * @param class-string<QueryBody> $bodyClass
     */
    private static function assertQuery(
        string $sql,
        string $expectedSql,
        string $bodyClass,
        QueryExpression $query,
    ): void
    {
        self::assertSame($expectedSql, $query->getSql());
        self::assertSame("({$expectedSql})", substr($sql, $query->getStartOffset() - 1, strlen($expectedSql) + 2));
        self::assertInstanceOf($bodyClass, $query->body);
        self::assertSame($expectedSql, $query->body->getSql());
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
