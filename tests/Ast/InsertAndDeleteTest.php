<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\ExplicitTable;
use ShipMonk\MySqlParser\Ast\Query\NamedTable;
use ShipMonk\MySqlParser\Ast\Query\TableValueConstructor;
use ShipMonk\MySqlParser\Ast\Statement\ColumnAssignment;
use ShipMonk\MySqlParser\Ast\Statement\DeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\DmlOption;
use ShipMonk\MySqlParser\Ast\Statement\ExplainStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertAssignments;
use ShipMonk\MySqlParser\Ast\Statement\InsertQuery;
use ShipMonk\MySqlParser\Ast\Statement\InsertSource;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertValues;
use ShipMonk\MySqlParser\Ast\Statement\MultiTableDeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\SingleTableDeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class InsertAndDeleteTest extends TestCase
{

    /**
     * @param class-string<InsertSource> $class
     * @param list<string>               $columns
     */
    #[DataProvider('provideInsertSources')]
    public function testInsertSource(
        string $sql,
        string $class,
        string $sourceSql,
        array $columns,
    ): void
    {
        foreach (['INSERT' => StatementKind::Insert, 'REPLACE' => StatementKind::Replace] as $verb => $kind) {
            $statement = self::parseInsert("{$verb} INTO t {$sql}");

            self::assertSame($kind, $statement->kind);
            self::assertInstanceOf($class, $statement->source);
            self::assertSame($sourceSql, $statement->source->getSql());
            self::assertSame($columns, self::getTexts($statement->source->getTargetColumns()));
            self::assertSame([], $statement->onDuplicateKeyUpdate);
        }
    }

    /**
     * @return iterable<array{string, class-string<InsertSource>, string, list<string>}>
     */
    public static function provideInsertSources(): iterable
    {
        yield ['(a, t.b) VALUES (1, 2), (3, DEFAULT)', InsertValues::class, '(a, t.b) VALUES (1, 2), (3, DEFAULT)', ['a', 't.b']];
        yield ['VALUE (1)', InsertValues::class, 'VALUE (1)', []];
        yield ['() VALUES ()', InsertValues::class, '() VALUES ()', []];
        yield ['SET a = 1, t.b = DEFAULT', InsertAssignments::class, 'SET a = 1, t.b = DEFAULT', ['a', 't.b']];
        yield ['SELECT * FROM u', InsertQuery::class, 'SELECT * FROM u', []];
        yield ['() SELECT 1', InsertQuery::class, '() SELECT 1', []];
        yield ['(a) (SELECT 1)', InsertQuery::class, '(a) (SELECT 1)', ['a']];
        yield ['(SELECT 1)', InsertQuery::class, '(SELECT 1)', []];
        yield ['(a) TABLE u', InsertQuery::class, '(a) TABLE u', ['a']];
        yield ['VALUES ROW(1, 2)', InsertQuery::class, 'VALUES ROW(1, 2)', []];
    }

    public function testInsertValuesKeepsRows(): void
    {
        $source = self::parseInsert('INSERT INTO t VALUES (1, a + 1), (), (DEFAULT, 2)')->source;
        self::assertInstanceOf(InsertValues::class, $source);
        self::assertSame([['1', 'a + 1'], [], ['DEFAULT', '2']], array_map(self::getTexts(...), $source->rows));

        $empty = self::parseInsert('INSERT INTO t () VALUES ()')->source;
        self::assertInstanceOf(InsertValues::class, $empty);
        self::assertSame([[]], $empty->rows);
    }

    public function testInsertAssignmentsKeepsAssignments(): void
    {
        $insert = self::parseInsert('INSERT INTO t SET a = 1, b = 2 AS new ON DUPLICATE KEY UPDATE b = new.b');
        self::assertInstanceOf(InsertAssignments::class, $insert->source);
        self::assertSame(['a = 1', 'b = 2'], self::getTexts($insert->source->assignments));
        self::assertSame(['a = 1', 'b = 2', 'b = new.b'], self::getTexts($insert->find(ColumnAssignment::class)));
    }

    public function testInsertKeepsPartitionsAndOptions(): void
    {
        $insert = self::parseInsert('INSERT LOW_PRIORITY IGNORE INTO db.t PARTITION (p0, `p 1`) (a) VALUES (1)');
        self::assertSame([DmlOption::LowPriority, DmlOption::Ignore], $insert->options);
        self::assertSame('db.t', $insert->table->getFullName());
        self::assertSame(['p0', 'p 1'], $insert->partitions);

        self::assertSame([DmlOption::Delayed], self::parseInsert('REPLACE DELAYED t SET a = 1')->options);
    }

    #[DataProvider('provideInsertsWithUpdate')]
    public function testOnDuplicateKeyUpdateIsAfterSource(
        string $sql,
        string $sourceSql,
    ): void
    {
        $insert = self::parseInsert("{$sql} ON DUPLICATE KEY UPDATE b = 1");
        self::assertSame($sourceSql, $insert->source->getSql());
        self::assertSame(['b = 1'], self::getTexts($insert->onDuplicateKeyUpdate));
        self::assertSame(['t', $sourceSql, 'b = 1'], self::getTexts($insert->getChildren()));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideInsertsWithUpdate(): iterable
    {
        yield ['INSERT INTO t (a) VALUES (1) AS new', '(a) VALUES (1) AS new'];
        yield ['INSERT INTO t SET a = 1', 'SET a = 1'];
        yield ['INSERT INTO t SET a = 1 AS new (x)', 'SET a = 1 AS new (x)'];
        yield ['INSERT INTO t SELECT a FROM u', 'SELECT a FROM u'];
        yield ['INSERT INTO t (a) VALUES ROW(1)', '(a) VALUES ROW(1)'];
    }

    public function testInsertQueryHoldsTableAndTableValueConstructor(): void
    {
        $table = self::parseInsert('INSERT INTO t TABLE u')->source;
        self::assertInstanceOf(InsertQuery::class, $table);
        self::assertInstanceOf(ExplicitTable::class, $table->query->body);

        $values = self::parseInsert('INSERT INTO t VALUES ROW(1, 2)')->source;
        self::assertInstanceOf(InsertQuery::class, $values);
        self::assertInstanceOf(TableValueConstructor::class, $values->query->body);
    }

    public function testInsertKeepsRowAlias(): void
    {
        $insert = self::parseInsert('INSERT INTO t (a, b) VALUES (1, 2) AS new (x, `y z`) ON DUPLICATE KEY UPDATE b = x');
        self::assertInstanceOf(InsertValues::class, $insert->source);
        self::assertNotNull($insert->source->rowAlias);
        self::assertSame('new', $insert->source->rowAlias->name);
        self::assertSame(['x', 'y z'], $insert->source->rowAlias->columns);
        self::assertSame('AS new (x, `y z`)', $insert->source->rowAlias->getSql());
        self::assertSame('(a, b) VALUES (1, 2) AS new (x, `y z`)', $insert->source->getSql());

        $set = self::parseInsert('INSERT INTO t SET a = 1 AS new');
        self::assertInstanceOf(InsertAssignments::class, $set->source);
        self::assertSame('new', $set->source->rowAlias?->name);
        self::assertSame([], $set->source->rowAlias->columns);

        $setWithColumns = self::parseInsert('INSERT INTO t SET a = 1 AS new (x)');
        self::assertInstanceOf(InsertAssignments::class, $setWithColumns->source);
        self::assertSame(['x'], $setWithColumns->source->rowAlias?->columns);

        $plain = self::parseInsert('INSERT INTO t VALUES (1)');
        self::assertInstanceOf(InsertValues::class, $plain->source);
        self::assertNull($plain->source->rowAlias);
    }

    public function testSingleTableDelete(): void
    {
        $delete = self::parseDelete('WITH c AS (SELECT 1) DELETE QUICK FROM s.t AS old PARTITION (p0, `p 1`) WHERE old.a = 1 ORDER BY b LIMIT 5');
        self::assertInstanceOf(SingleTableDeleteStatement::class, $delete);
        self::assertSame([DmlOption::Quick], $delete->options);
        self::assertSame('s.t AS old PARTITION (p0, `p 1`)', $delete->table->getSql());
        self::assertSame('s.t', $delete->table->table->getFullName());
        self::assertSame('old', $delete->table->alias);
        self::assertSame(['p0', 'p 1'], $delete->table->partitions);
        self::assertSame([$delete->table], $delete->getTables());
        self::assertNotNull($delete->with);
        self::assertSame('old.a = 1', $delete->where?->getSql());
        self::assertSame(['b'], self::getTexts($delete->orderBy));
        self::assertSame('5', $delete->limit?->count->getSql());

        $implicitAlias = self::parseDelete('DELETE FROM t old');
        self::assertInstanceOf(SingleTableDeleteStatement::class, $implicitAlias);
        self::assertSame('old', $implicitAlias->table->alias);

        $plain = self::parseDelete('DELETE FROM t WHERE a = 1');
        self::assertInstanceOf(SingleTableDeleteStatement::class, $plain);
        self::assertSame('t', $plain->table->getSql());
        self::assertNull($plain->table->alias);
        self::assertSame([], $plain->table->partitions);
    }

    #[DataProvider('provideMultiTableDeletes')]
    public function testMultiTableDelete(string $sql): void
    {
        $delete = self::parseDelete($sql);
        self::assertInstanceOf(MultiTableDeleteStatement::class, $delete);
        self::assertSame(['x', 's.u'], array_map(static fn (TableName $target): string => $target->getFullName(), $delete->targets));
        self::assertSame(['t AS x', 's.u'], self::getTexts($delete->tables));
        self::assertSame($delete->tables, $delete->getTables());
        self::assertSame(['t AS x', 's.u'], self::getTexts($delete->find(NamedTable::class)));
        self::assertSame('x.a = 1', $delete->where?->getSql());
        self::assertSame([DmlOption::Quick, DmlOption::Ignore], $delete->options);
        self::assertSame('WITH c AS (SELECT ?)', $delete->with?->getSql());
        self::assertCount(1, $delete->find(Placeholder::class));
        self::assertSame($sql, $delete->getSql());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideMultiTableDeletes(): iterable
    {
        yield ['WITH c AS (SELECT ?) DELETE QUICK IGNORE x, s.u.* FROM t AS x, s.u WHERE x.a = 1'];
        yield ['WITH c AS (SELECT ?) DELETE QUICK IGNORE FROM x.*, s.u USING t AS x, s.u WHERE x.a = 1'];
    }

    /**
     * The parser sets the range of a top-level statement again, so only a nested statement shows the range of its own.
     */
    #[DataProvider('provideStatementsInExplain')]
    public function testRangeOfStatementInExplain(string $sql): void
    {
        $explain = TestParser::create()->parseSingleStatement("EXPLAIN {$sql}");
        self::assertInstanceOf(ExplainStatement::class, $explain);
        self::assertSame($sql, $explain->statement->getSql());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideStatementsInExplain(): iterable
    {
        yield ['INSERT INTO t VALUES (1) ON DUPLICATE KEY UPDATE a = 2'];
        yield ['WITH c AS (SELECT 1) DELETE FROM t WHERE a = 1'];
        yield ['DELETE t FROM t'];
        yield ['WITH c AS (SELECT 1) DELETE t FROM t JOIN c'];
        yield ['WITH c AS (SELECT 1) DELETE FROM t USING t JOIN c'];
    }

    /**
     * @param list<Node> $nodes
     * @return list<string>
     */
    private static function getTexts(array $nodes): array
    {
        return array_map(static fn (Node $node): string => $node->getSql(), $nodes);
    }

    private static function parseInsert(string $sql): InsertStatement
    {
        $statement = TestParser::create()->parseSingleStatement($sql);
        self::assertInstanceOf(InsertStatement::class, $statement);

        return $statement;
    }

    private static function parseDelete(string $sql): DeleteStatement
    {
        $statement = TestParser::create()->parseSingleStatement($sql);
        self::assertInstanceOf(DeleteStatement::class, $statement);

        return $statement;
    }

}
