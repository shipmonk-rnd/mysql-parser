<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddPartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddPartitionsByCount;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\CoalescePartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropPartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ExchangePartition;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordActionKind;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\OrderBy;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\PartitionOperation;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\PartitionOperationKind;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\PartitionOperationOption;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ReorganizePartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ReorganizePartitionsWithoutInto;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\HashPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\KeyPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\ListPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitioningMethod;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionValuesIn;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionValuesLessThan;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\RangePartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\PartitioningClause;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Ddl\TableOptionValueKind;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\MaxValueKeyword;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;
use ShipMonk\MySqlParser\MySqlParser;
use function array_map;

final class PartitioningTest extends TestCase
{

    /**
     * @param list<string>|string $by columns, or text of the expression
     */
    #[DataProvider('provideMethods')]
    public function testMethod(
        string $sql,
        PartitioningMethod $expected,
        array|string $by,
    ): void
    {
        $method = self::parsePartitioning($sql)->method;

        self::assertSame($expected::class, $method::class);
        self::assertSame($sql, $method->getSql());

        if ($method instanceof KeyPartitioning && $expected instanceof KeyPartitioning) {
            self::assertSame([$expected->linear, $expected->algorithm, $by], [$method->linear, $method->algorithm, $method->columns]);
        } elseif ($method instanceof HashPartitioning && $expected instanceof HashPartitioning) {
            self::assertSame([$expected->linear, $by], [$method->linear, $method->expression->getSql()]);
        } elseif ($method instanceof RangePartitioning || $method instanceof ListPartitioning) {
            self::assertSame($by, $method->by instanceof Expression ? $method->by->getSql() : $method->by);
        }
    }

    /**
     * @return iterable<array{string, PartitioningMethod, list<string>|string}>
     */
    public static function provideMethods(): iterable
    {
        $expression = new Identifier(['a']);

        yield ['HASH (a + 1)', new HashPartitioning($expression, linear: false), 'a + 1'];
        yield ['LINEAR HASH (a)', new HashPartitioning($expression, linear: true), 'a'];
        yield ['KEY ()', new KeyPartitioning([], algorithm: null, linear: false), []];
        yield ['LINEAR KEY ALGORITHM = 2 (a, b)', new KeyPartitioning([], algorithm: '2', linear: true), ['a', 'b']];
        yield ['RANGE (YEAR(a))', new RangePartitioning($expression), 'YEAR(a)'];
        yield ['RANGE COLUMNS (a, `b`)', new RangePartitioning($expression), ['a', 'b']];
        yield ['LIST (a)', new ListPartitioning($expression), 'a'];
        yield ['LIST COLUMNS (a)', new ListPartitioning($expression), ['a']];
    }

    public function testSubpartitions(): void
    {
        $partitioning = self::parsePartitioning(
            "RANGE (a) PARTITIONS 2 SUBPARTITION BY LINEAR KEY (b) SUBPARTITIONS 3 (
                PARTITION p0 VALUES LESS THAN (10) ENGINE = InnoDB COMMENT 'old' (SUBPARTITION s0 TABLESPACE ts MAX_ROWS = 5, SUBPARTITION 's1' INDEX DIRECTORY '/i'),
                PARTITION p1 VALUES LESS THAN MAXVALUE
            )",
        );

        self::assertSame('2', $partitioning->partitionCount);
        self::assertInstanceOf(KeyPartitioning::class, $partitioning->subpartitionMethod);
        self::assertTrue($partitioning->subpartitionMethod->linear);
        self::assertSame(['b'], $partitioning->subpartitionMethod->columns);
        self::assertSame('3', $partitioning->subpartitionCount);

        [$p0, $p1] = $partitioning->definitions;
        self::assertSame(['p0', 'p1'], [$p0->name, $p1->name]);
        self::assertSame(
            [['ENGINE', 'InnoDB', TableOptionValueKind::Name], ['COMMENT', 'old', TableOptionValueKind::String]],
            self::describeOptions($p0->options),
        );

        [$s0, $s1] = $p0->subpartitions;
        self::assertSame(['s0', 's1'], [$s0->name, $s1->name]);
        self::assertSame(
            [['TABLESPACE', 'ts', TableOptionValueKind::Name], ['MAX_ROWS', '5', TableOptionValueKind::Number]],
            self::describeOptions($s0->options),
        );
        self::assertSame([['INDEX DIRECTORY', '/i', TableOptionValueKind::String]], self::describeOptions($s1->options));
        self::assertSame("SUBPARTITION 's1' INDEX DIRECTORY '/i'", $s1->getSql());

        self::assertSame([], $p1->options);
        self::assertSame([], $p1->subpartitions);
        self::assertSame('PARTITION p1 VALUES LESS THAN MAXVALUE', $p1->getSql());
    }

    public function testMethodWithoutDefinitions(): void
    {
        $partitioning = self::parsePartitioning('HASH (a)');

        self::assertNull($partitioning->partitionCount);
        self::assertNull($partitioning->subpartitionMethod);
        self::assertNull($partitioning->subpartitionCount);
        self::assertSame([], $partitioning->definitions);
    }

    public function testValues(): void
    {
        $range = self::parsePartitioning('RANGE COLUMNS (a, b) (PARTITION p0 VALUES LESS THAN (1 + 1, MAXVALUE), PARTITION p1 VALUES LESS THAN MAXVALUE, PARTITION p2)')->definitions;

        self::assertInstanceOf(PartitionValuesLessThan::class, $range[0]->values);
        self::assertSame(['1 + 1', 'MAXVALUE'], self::getTexts($range[0]->values->values));
        self::assertInstanceOf(MaxValueKeyword::class, $range[0]->values->values[1]);
        self::assertInstanceOf(PartitionValuesLessThan::class, $range[1]->values);
        self::assertInstanceOf(MaxValueKeyword::class, $range[1]->values->values[0]);
        self::assertNull($range[2]->values);

        $list = self::parsePartitioning('LIST COLUMNS (a, b) (PARTITION p0 VALUES IN ((1, 2), (3, NULL)), PARTITION p1 VALUES IN (5, 6))')->definitions;

        self::assertInstanceOf(PartitionValuesIn::class, $list[0]->values);
        self::assertSame([['1', '2'], ['3', 'NULL']], array_map(self::getTexts(...), $list[0]->values->rows));
        self::assertInstanceOf(PartitionValuesIn::class, $list[1]->values);
        self::assertSame([['5'], ['6']], array_map(self::getTexts(...), $list[1]->values->rows));
    }

    public function testFindReachesPartitionValues(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement('CREATE TABLE t (a INT) PARTITION BY RANGE (a) (PARTITION p0 VALUES LESS THAN (1), PARTITION p1 VALUES LESS THAN MAXVALUE)');

        self::assertCount(2, $statement->find(PartitionDefinition::class));
        self::assertCount(1, $statement->find(MaxValueKeyword::class));
    }

    public function testAddPartitions(): void
    {
        $byCount = self::parseAction('ADD PARTITION LOCAL PARTITIONS 3');
        self::assertInstanceOf(AddPartitionsByCount::class, $byCount);
        self::assertSame(['3', true], [$byCount->count, $byCount->noWriteToBinlog]);

        $bare = self::parseAction('ADD PARTITION');
        self::assertInstanceOf(AddPartitions::class, $bare);
        self::assertSame([], $bare->definitions);

        $byDefinitions = self::parseAction('ADD PARTITION (PARTITION p0 VALUES IN (1), PARTITION p1 VALUES IN (2))');
        self::assertInstanceOf(AddPartitions::class, $byDefinitions);
        self::assertSame(['p0', 'p1'], self::getNames($byDefinitions->definitions));
        self::assertFalse($byDefinitions->noWriteToBinlog);
    }

    public function testDropAndCoalescePartitions(): void
    {
        $drop = self::parseAction('DROP PARTITION p0, `p 1`');
        self::assertInstanceOf(DropPartitions::class, $drop);
        self::assertSame(['p0', 'p 1'], $drop->partitions);

        $coalesce = self::parseAction('COALESCE PARTITION NO_WRITE_TO_BINLOG 2');
        self::assertInstanceOf(CoalescePartitions::class, $coalesce);
        self::assertSame('2', $coalesce->count);
        self::assertTrue($coalesce->noWriteToBinlog);
    }

    public function testReorganizePartitions(): void
    {
        $reorganize = self::parseAction('REORGANIZE PARTITION p0, p1 INTO (PARTITION p VALUES LESS THAN (10))');
        self::assertInstanceOf(ReorganizePartitions::class, $reorganize);
        self::assertSame(['p0', 'p1'], $reorganize->partitions);
        self::assertSame(['p'], self::getNames($reorganize->definitions));
        self::assertFalse($reorganize->noWriteToBinlog);

        $withoutInto = self::parseAction('REORGANIZE PARTITION NO_WRITE_TO_BINLOG');
        self::assertInstanceOf(ReorganizePartitionsWithoutInto::class, $withoutInto);
        self::assertTrue($withoutInto->noWriteToBinlog);
    }

    #[DataProvider('provideExchangeValidations')]
    public function testExchangePartition(
        string $suffix,
        ?bool $validation,
    ): void
    {
        $exchange = self::parseAction("EXCHANGE PARTITION p0 WITH TABLE s.u{$suffix}");

        self::assertInstanceOf(ExchangePartition::class, $exchange);
        self::assertSame('p0', $exchange->partition);
        self::assertSame('s.u', $exchange->table->getFullName());
        self::assertSame($validation, $exchange->validation);
    }

    /**
     * @return iterable<array{string, bool|null}>
     */
    public static function provideExchangeValidations(): iterable
    {
        yield ['', null];
        yield [' WITH VALIDATION', true];
        yield [' WITHOUT VALIDATION', false];
    }

    /**
     * @param list<string>|null              $partitions
     * @param list<PartitionOperationOption> $options
     */
    #[DataProvider('provideOperations')]
    public function testPartitionOperation(
        string $sql,
        PartitionOperationKind $kind,
        ?array $partitions,
        bool $noWriteToBinlog,
        array $options,
    ): void
    {
        $operation = self::parseAction($sql);

        self::assertInstanceOf(PartitionOperation::class, $operation);
        self::assertSame($kind, $operation->kind);
        self::assertSame($partitions, $operation->partitions);
        self::assertSame($noWriteToBinlog, $operation->noWriteToBinlog);
        self::assertSame($options, $operation->options);
        self::assertTrue($operation->isStandalone());
    }

    /**
     * @return iterable<array{string, PartitionOperationKind, list<string>|null, bool, list<PartitionOperationOption>}>
     */
    public static function provideOperations(): iterable
    {
        yield ['TRUNCATE PARTITION p0, p1', PartitionOperationKind::Truncate, ['p0', 'p1'], false, []];
        yield ['REBUILD PARTITION LOCAL ALL', PartitionOperationKind::Rebuild, null, true, []];
        yield ['OPTIMIZE PARTITION p0', PartitionOperationKind::Optimize, ['p0'], false, []];
        yield ['ANALYZE PARTITION NO_WRITE_TO_BINLOG p0', PartitionOperationKind::Analyze, ['p0'], true, []];
        yield ['CHECK PARTITION ALL FOR UPGRADE FAST CHANGED', PartitionOperationKind::Check, null, false, [PartitionOperationOption::ForUpgrade, PartitionOperationOption::Fast, PartitionOperationOption::Changed]];
        yield ['REPAIR PARTITION p0 QUICK USE_FRM', PartitionOperationKind::Repair, ['p0'], false, [PartitionOperationOption::Quick, PartitionOperationOption::UseFrm]];
        yield ['DISCARD PARTITION p0 TABLESPACE', PartitionOperationKind::DiscardTablespace, ['p0'], false, []];
        yield ['IMPORT PARTITION ALL TABLESPACE', PartitionOperationKind::ImportTablespace, null, false, []];
    }

    #[DataProvider('provideKeywordActions')]
    public function testKeywordAction(
        KeywordActionKind $kind,
        bool $isStandalone,
    ): void
    {
        $action = self::parseAction($kind->value);

        self::assertInstanceOf(KeywordAction::class, $action);
        self::assertSame($kind, $action->kind);
        self::assertSame($isStandalone, $action->isStandalone());
    }

    /**
     * @return iterable<array{KeywordActionKind, bool}>
     */
    public static function provideKeywordActions(): iterable
    {
        yield [KeywordActionKind::Force, false];
        yield [KeywordActionKind::EnableKeys, false];
        yield [KeywordActionKind::DisableKeys, false];
        yield [KeywordActionKind::DiscardTablespace, true];
        yield [KeywordActionKind::ImportTablespace, true];
        yield [KeywordActionKind::SecondaryLoad, true];
        yield [KeywordActionKind::SecondaryUnload, true];
    }

    public function testOrderBy(): void
    {
        $orderBy = self::parseAction('ORDER BY a, t.b DESC');

        self::assertInstanceOf(OrderBy::class, $orderBy);
        self::assertFalse($orderBy->isStandalone());
        self::assertSame(['a', 't.b'], [$orderBy->items[0]->expression->getSql(), $orderBy->items[1]->expression->getSql()]);
        self::assertSame([null, SortDirection::Desc], [$orderBy->items[0]->direction, $orderBy->items[1]->direction]);
        self::assertSame('t.b DESC', $orderBy->items[1]->getSql());
    }

    private static function parsePartitioning(string $sql): PartitioningClause
    {
        $statement = (new MySqlParser())->parseSingleStatement("CREATE TABLE t (a INT, b INT) PARTITION BY {$sql}");

        self::assertInstanceOf(CreateTableStatement::class, $statement);
        self::assertNotNull($statement->partitioning);
        self::assertSame("PARTITION BY {$sql}", $statement->partitioning->getSql());

        return $statement->partitioning;
    }

    private static function parseAction(string $sql): AlterAction
    {
        $statement = (new MySqlParser())->parseSingleStatement("ALTER TABLE t {$sql}");

        self::assertInstanceOf(AlterTableStatement::class, $statement);
        self::assertCount(1, $statement->actions);
        self::assertSame($sql, $statement->actions[0]->getSql());

        return $statement->actions[0];
    }

    /**
     * @param list<TableOption> $options
     * @return list<array{string, string, TableOptionValueKind}>
     */
    private static function describeOptions(array $options): array
    {
        return array_map(static fn (TableOption $option): array => [$option->name, $option->value, $option->valueKind], $options);
    }

    /**
     * @param list<PartitionDefinition> $definitions
     * @return list<string>
     */
    private static function getNames(array $definitions): array
    {
        return array_map(static fn (PartitionDefinition $definition): string => $definition->name, $definitions);
    }

    /**
     * @param list<Expression> $expressions
     * @return list<string>
     */
    private static function getTexts(array $expressions): array
    {
        return array_map(static fn (Expression $expression): string => $expression->getSql(), $expressions);
    }

}
