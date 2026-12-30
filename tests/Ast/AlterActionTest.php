<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddForeignKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ConvertToCharset;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnVisibility;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetTableOption;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\PartitioningClause;
use ShipMonk\MySqlParser\Ast\Ddl\RemovePartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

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

    public function testPrintsActionsOfTwoStatementsInGivenOrder(): void
    {
        foreach (['', '                    '] as $spaces) {
            $convert = self::parseAlterTable("ALTER TABLE t {$spaces}CONVERT TO CHARACTER SET utf8mb4");
            $collate = self::parseAlterTable('ALTER TABLE t COLLATE utf8mb4_bin');

            self::assertSame(
                "ALTER TABLE t\n    CONVERT TO CHARACTER SET utf8mb4,\n    COLLATE utf8mb4_bin",
                (new SqlPrinter())->print(new AlterTableStatement($convert->table, [...$convert->actions, ...$collate->actions], null, null, null, null)),
            );
            self::assertSame(
                "ALTER TABLE t\n    COLLATE utf8mb4_bin,\n    CONVERT TO CHARACTER SET utf8mb4",
                (new SqlPrinter())->print(new AlterTableStatement($convert->table, [...$collate->actions, ...$convert->actions], null, null, null, null)),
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

        $handBuilt = new AlterTableStatement(new TableName(null, 't'), [], null, null, null, new RemovePartitioning());
        self::assertSame("ALTER TABLE t\nREMOVE PARTITIONING", (new SqlPrinter(options: TestParser::createOptions()))->print($handBuilt));
    }

    private static function parseAlterTable(string $sql): AlterTableStatement
    {
        $statement = TestParser::create()->parseSingleStatement($sql);
        self::assertInstanceOf(AlterTableStatement::class, $statement);

        return $statement;
    }

}
