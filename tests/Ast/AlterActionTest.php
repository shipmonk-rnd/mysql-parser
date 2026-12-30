<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddForeignKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ConvertToCharset;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropPartitions;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnVisibility;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetTableOption;
use ShipMonk\MySqlParser\Ast\Ddl\AlterAlgorithm;
use ShipMonk\MySqlParser\Ast\Ddl\AlterLock;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\PartitioningClause;
use ShipMonk\MySqlParser\Ast\Ddl\RemovePartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Query\OrderByItem;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;
use function array_reverse;

final class AlterActionTest extends TestCase
{

    public function testListFormOfAddGivesOneActionForEachItem(): void
    {
        $statement = self::parseAlterTable('ALTER TABLE t ADD COLUMN (a INT, INDEX (a), FOREIGN KEY (a) REFERENCES u (id), CHECK (a > 0)), ADD b INT');

        self::assertSame(
            [AddColumn::class, AddIndex::class, AddForeignKey::class, AddCheck::class, AddColumn::class],
            array_map(static fn (AlterAction $action): string => $action::class, $statement->actions),
        );
        self::assertSame(
            ['a INT', 'INDEX (a)', 'FOREIGN KEY (a) REFERENCES u (id)', 'CHECK (a > 0)', 'ADD b INT'],
            array_map(static fn (AlterAction $action): string => $action->getSql(), $statement->actions),
        );
        self::assertCount(2, $statement->find(AddColumn::class));
        self::assertSame(
            "ALTER TABLE t\n    ADD COLUMN a INT,\n    ADD INDEX (a),\n    ADD FOREIGN KEY (a) REFERENCES u (id),\n    ADD CHECK (a > 0),\n    ADD COLUMN b INT",
            (new SqlPrinter())->print($statement),
        );
    }

    public function testAlterColumnActions(): void
    {
        $statement = self::parseAlterTable('ALTER TABLE t ALTER a SET DEFAULT (1 + 1), ALTER COLUMN b DROP DEFAULT, ALTER c SET VISIBLE, ALTER d SET INVISIBLE');
        [$setDefault, $dropDefault, $setVisible, $setInvisible] = $statement->actions;

        self::assertInstanceOf(SetColumnDefault::class, $setDefault);
        self::assertSame(['a', '(1 + 1)'], [$setDefault->name, $setDefault->value->getSql()]);
        self::assertSame([$setDefault->value], $setDefault->getChildren());
        self::assertInstanceOf(DropColumnDefault::class, $dropDefault);
        self::assertSame('b', $dropDefault->name);
        self::assertInstanceOf(SetColumnVisibility::class, $setVisible);
        self::assertSame(['c', true], [$setVisible->name, $setVisible->visible]);
        self::assertInstanceOf(SetColumnVisibility::class, $setInvisible);
        self::assertSame(['d', false], [$setInvisible->name, $setInvisible->visible]);
    }

    public function testPrintsHandBuiltAlterColumnActions(): void
    {
        $statement = new AlterTableStatement(
            new TableName(null, 't'),
            [
                new SetColumnDefault('a', new Literal(LiteralType::Integer, '5', null)),
                new DropColumnDefault('b'),
                new SetColumnVisibility('c', visible: false),
            ],
            [],
            null,
            null,
            null,
            null,
        );

        self::assertSame(
            "ALTER TABLE t\n    ALTER COLUMN a SET DEFAULT 5,\n    ALTER COLUMN b DROP DEFAULT,\n    ALTER COLUMN c SET INVISIBLE",
            (new SqlPrinter(options: TestParser::createOptions()))->print($statement),
        );
    }

    public function testTableOptionsAreActionsInSourceOrder(): void
    {
        $statement = self::parseAlterTable("ALTER TABLE t COLLATE utf8mb4_bin COMMENT = 'x', CONVERT TO CHARACTER SET utf8mb4, ENGINE InnoDB, FORCE");

        self::assertSame(
            [SetTableOption::class, SetTableOption::class, ConvertToCharset::class, SetTableOption::class, KeywordAction::class],
            array_map(static fn (AlterAction $action): string => $action::class, $statement->actions),
        );
        self::assertSame(
            ['COLLATE utf8mb4_bin', "COMMENT = 'x'", 'CONVERT TO CHARACTER SET utf8mb4', 'ENGINE InnoDB', 'FORCE'],
            array_map(static fn (AlterAction $action): string => $action->getSql(), $statement->actions),
        );
        self::assertSame(
            [TableOption::COLLATE, TableOption::COMMENT, TableOption::ENGINE],
            array_map(static fn (TableOption $option): string => $option->name, $statement->getOptions()),
        );
        self::assertFalse($statement->actions[0]->isStandalone());
    }

    public function testLastModifierWins(): void
    {
        $first = self::parseAlterTable('ALTER TABLE t ALGORITHM COPY, LOCK SHARED, WITH VALIDATION, FORCE, ALGORITHM INPLACE, LOCK NONE, WITHOUT VALIDATION');
        self::assertSame([AlterAlgorithm::Inplace, AlterLock::None, false], [$first->algorithm, $first->lock, $first->validation]);

        $second = self::parseAlterTable('ALTER TABLE t ALGORITHM INPLACE, LOCK NONE, WITHOUT VALIDATION, FORCE, ALGORITHM COPY, LOCK SHARED, WITH VALIDATION');
        self::assertSame([AlterAlgorithm::Copy, AlterLock::Shared, true], [$second->algorithm, $second->lock, $second->validation]);
    }

    /**
     * @param list<string> $statements
     */
    #[DataProvider('provideActionsThatCannotBeTogether')]
    public function testActionsThatCannotBeTogetherCannotBePrinted(
        array $statements,
        string $expectedMessage,
    ): void
    {
        $actions = [];
        $orderBy = [];
        $partitioning = null;
        foreach ($statements as $sql) {
            $statement = self::parseAlterTable($sql);
            $actions = [...$actions, ...$statement->actions];
            $orderBy = [...$orderBy, ...$statement->orderBy];
            $partitioning ??= $statement->partitioning;
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($expectedMessage);

        (new SqlPrinter())->print(new AlterTableStatement(new TableName(null, 't'), $actions, $orderBy, null, null, null, $partitioning));
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function provideActionsThatCannotBeTogether(): iterable
    {
        $standalone = 'ALTER TABLE cannot have ' . DropPartitions::class . ' with another action, ORDER BY or partitioning.';

        yield 'standalone action first' => [['ALTER TABLE t DROP PARTITION p', "ALTER TABLE t COMMENT 'x'"], $standalone];
        yield 'standalone action last' => [["ALTER TABLE t COMMENT 'x'", 'ALTER TABLE t DROP PARTITION p'], $standalone];
        yield 'standalone action and ORDER BY' => [['ALTER TABLE t DROP PARTITION p', 'ALTER TABLE t ORDER BY a'], $standalone];
        yield 'standalone action and partitioning' => [['ALTER TABLE t DROP PARTITION p', 'ALTER TABLE t REMOVE PARTITIONING'], $standalone];
    }

    public function testOrderByIsAfterActions(): void
    {
        $statement = self::parseAlterTable('ALTER TABLE t FORCE, LOCK NONE, order by a, t.b desc PARTITION BY HASH (a)');

        self::assertCount(1, $statement->actions);
        self::assertSame(['a', 't.b desc'], array_map(static fn (OrderByItem $item): string => $item->getSql(), $statement->orderBy));
        self::assertSame(['a', 't.b'], array_map(static fn (OrderByItem $item): string => $item->expression->getSql(), $statement->orderBy));
        self::assertSame([null, SortDirection::Desc], array_map(static fn (OrderByItem $item): ?SortDirection => $item->direction, $statement->orderBy));
        self::assertSame([$statement->table, ...$statement->actions, ...$statement->orderBy, $statement->partitioning], $statement->getChildren());
        self::assertSame("ALTER TABLE t\n    FORCE,\n    LOCK NONE,\n    ORDER BY a, t.b DESC\nPARTITION BY HASH (a)", (new SqlPrinter())->print($statement));
    }

    public function testRepeatedTableOptionsStayAndPartitionOptionsAreSeparate(): void
    {
        $statement = self::parseAlterTable("ALTER TABLE t COMMENT 'one', COMMENT 'two' PARTITION BY HASH (a) (PARTITION p COMMENT 'three')");
        $getValue = static fn (TableOption $option): string => $option->value;

        self::assertSame(['one', 'two'], array_map($getValue, $statement->getOptions()));
        self::assertSame(['one', 'two', 'three'], array_map($getValue, $statement->find(TableOption::class)));
    }

    public function testRearrangedActionsOfOneStatementKeepGivenOrder(): void
    {
        $statement = self::parseAlterTable('ALTER TABLE t COLLATE utf8mb4_bin, CONVERT TO CHARACTER SET utf8mb4');
        $actions = array_reverse($statement->actions);
        $rearranged = new AlterTableStatement($statement->table, $actions, [], null, null, null, null);

        self::assertSame([$statement->table, ...$actions], $rearranged->getChildren());
        self::assertSame($actions, $rearranged->find(AlterAction::class));
    }

    public function testPrintsActionsOfTwoStatementsInGivenOrder(): void
    {
        foreach (['', '                    '] as $spaces) {
            $convert = self::parseAlterTable("ALTER TABLE t {$spaces}CONVERT TO CHARACTER SET utf8mb4");
            $collate = self::parseAlterTable('ALTER TABLE t COLLATE utf8mb4_bin');

            self::assertSame(
                "ALTER TABLE t\n    CONVERT TO CHARACTER SET utf8mb4,\n    COLLATE utf8mb4_bin",
                (new SqlPrinter())->print(new AlterTableStatement($convert->table, [...$convert->actions, ...$collate->actions], [], null, null, null, null)),
            );
            self::assertSame(
                "ALTER TABLE t\n    COLLATE utf8mb4_bin,\n    CONVERT TO CHARACTER SET utf8mb4",
                (new SqlPrinter())->print(new AlterTableStatement($convert->table, [...$collate->actions, ...$convert->actions], [], null, null, null, null)),
            );
        }
    }

    public function testPartitioningOrRemovePartitioning(): void
    {
        $partitioned = self::parseAlterTable('ALTER TABLE t FORCE PARTITION BY HASH (a)');
        self::assertInstanceOf(PartitioningClause::class, $partitioned->partitioning);

        $removed = self::parseAlterTable('ALTER TABLE t FORCE REMOVE PARTITIONING');
        self::assertInstanceOf(RemovePartitioning::class, $removed->partitioning);
        self::assertSame('REMOVE PARTITIONING', $removed->partitioning->getSql());
        self::assertSame([], $removed->partitioning->getChildren());

        $handBuilt = new AlterTableStatement(new TableName(null, 't'), [], [], null, null, null, new RemovePartitioning());
        self::assertSame("ALTER TABLE t\nREMOVE PARTITIONING", (new SqlPrinter(options: TestParser::createOptions()))->print($handBuilt));
    }

    private static function parseAlterTable(string $sql): AlterTableStatement
    {
        $statement = TestParser::create()->parseSingleStatement($sql);
        self::assertInstanceOf(AlterTableStatement::class, $statement);

        return $statement;
    }

}
