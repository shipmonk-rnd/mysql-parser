<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterConstraint;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CheckDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableAsQuery;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableLikeStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DuplicateHandling;
use ShipMonk\MySqlParser\Ast\Ddl\ForeignKeyDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\GeneratedColumn;
use ShipMonk\MySqlParser\Ast\Ddl\GeneratedColumnStorage;
use ShipMonk\MySqlParser\Ast\Ddl\IndexDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\IndexKind;
use ShipMonk\MySqlParser\Ast\Ddl\IndexPart;
use ShipMonk\MySqlParser\Ast\Ddl\IndexType;
use ShipMonk\MySqlParser\Ast\Ddl\KeyColumn;
use ShipMonk\MySqlParser\Ast\Ddl\ReferenceDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\TableCreationStatement;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class TableDefinitionTest extends TestCase
{

    #[DataProvider('provideConstraints')]
    public function testConstraintKeywordWithoutNameIsNotPrinted(
        string $definition,
        string $printed,
    ): void
    {
        $create = self::parseCreateTable("CREATE TABLE t (a INT, CONSTRAINT {$definition})");
        $constraint = $create->elements[1];
        self::assertTrue($constraint instanceof IndexDefinition || $constraint instanceof ForeignKeyDefinition || $constraint instanceof CheckDefinition);
        self::assertNull($constraint->constraintName);
        self::assertSame("CONSTRAINT {$definition}", $constraint->getSql());

        self::assertSame("CREATE TABLE t (\n    a INT,\n    {$printed}\n)", (new SqlPrinter())->print($create));
        self::assertSame(
            "ALTER TABLE t\n    ADD {$printed}",
            (new SqlPrinter())->print(TestParser::create()->parseSingleStatement("ALTER TABLE t ADD CONSTRAINT {$definition}")),
        );
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideConstraints(): iterable
    {
        yield ['PRIMARY KEY (a)', 'PRIMARY KEY (a)'];
        yield ['UNIQUE KEY i (a)', 'UNIQUE INDEX i (a)'];
        yield ['FOREIGN KEY (a) REFERENCES u (id)', 'FOREIGN KEY (a) REFERENCES u (id)'];
        yield ['CHECK (a > 0)', 'CHECK (a > 0)'];
    }

    public function testNamedKeyConstraint(): void
    {
        foreach (['UNIQUE (a)' => IndexKind::Unique, 'PRIMARY KEY (a)' => IndexKind::PrimaryKey] as $definition => $kind) {
            $index = self::parseCreateTable("CREATE TABLE t (a INT, CONSTRAINT c {$definition})")->elements[1];

            self::assertInstanceOf(IndexDefinition::class, $index);
            self::assertSame([$kind, 'c', null], [$index->kind, $index->constraintName, $index->name]);
        }
    }

    public function testLastIndexTypeWins(): void
    {
        $create = self::parseCreateTable('CREATE TABLE t (a INT, UNIQUE i (a) USING HASH USING BTREE, UNIQUE j USING BTREE (a) USING HASH)');

        self::assertSame(
            [IndexType::Btree, IndexType::Hash],
            array_map(static fn (IndexDefinition $index): ?IndexType => $index->type, $create->find(IndexDefinition::class)),
        );
    }

    public function testConstraintKeywordOfColumnCheck(): void
    {
        $create = self::parseCreateTable('CREATE TABLE t (a INT CONSTRAINT CHECK (a > 0) CONSTRAINT c CHECK (a < 9))');

        self::assertSame(
            [null, 'c'],
            array_map(static fn (CheckDefinition $check): ?string => $check->constraintName, $create->getColumns()[0]->checks),
        );
        self::assertSame(
            ['CONSTRAINT CHECK (a > 0)', 'CONSTRAINT c CHECK (a < 9)'],
            array_map(static fn (CheckDefinition $check): string => $check->getSql(), $create->getColumns()[0]->checks),
        );
        self::assertSame("CREATE TABLE t (\n    a INT CHECK (a > 0) CONSTRAINT c CHECK (a < 9)\n)", (new SqlPrinter())->print($create));
    }

    public function testAlterCheckIsNotAlterConstraint(): void
    {
        $alter = TestParser::create()->parseSingleStatement('ALTER TABLE t ALTER CHECK c NOT ENFORCED, ALTER CONSTRAINT d ENFORCED');
        self::assertInstanceOf(AlterTableStatement::class, $alter);

        [$alterCheck, $alterConstraint] = $alter->actions;

        self::assertInstanceOf(AlterCheck::class, $alterCheck);
        self::assertSame(['c', false], [$alterCheck->name, $alterCheck->enforced]);
        self::assertInstanceOf(AlterConstraint::class, $alterConstraint);
        self::assertSame(['d', true], [$alterConstraint->name, $alterConstraint->enforced]);
        self::assertSame(['ALTER CHECK c NOT ENFORCED', 'ALTER CONSTRAINT d ENFORCED'], [$alterCheck->getSql(), $alterConstraint->getSql()]);
        self::assertSame("ALTER TABLE t\n    ALTER CHECK c NOT ENFORCED,\n    ALTER CONSTRAINT d ENFORCED", (new SqlPrinter())->print($alter));
    }

    public function testGeneratedColumn(): void
    {
        $create = self::parseCreateTable('CREATE TABLE t (a INT, b INT GENERATED ALWAYS AS (a + 1) STORED NOT NULL, c INT COLLATE binary AS (a) VIRTUAL, d INT AS (a - 1) UNIQUE)');
        [$a, $b, $c, $d] = $create->getColumns();

        self::assertNull($a->generated);
        self::assertSame(['a + 1', GeneratedColumnStorage::Stored], [$b->generated?->expression->getSql(), $b->generated?->storage]);
        self::assertSame(['a', GeneratedColumnStorage::Virtual], [$c->generated?->expression->getSql(), $c->generated?->storage]);
        self::assertSame(['a - 1', null], [$d->generated?->expression->getSql(), $d->generated?->storage]);
        self::assertSame(
            ['GENERATED ALWAYS AS (a + 1) STORED', 'AS (a) VIRTUAL', 'AS (a - 1)'],
            array_map(static fn (GeneratedColumn $generated): string => $generated->getSql(), $create->find(GeneratedColumn::class)),
        );
        self::assertSame(
            <<<'SQL'
                CREATE TABLE t (
                    a INT,
                    b INT GENERATED ALWAYS AS (a + 1) STORED NOT NULL,
                    c INT COLLATE `binary` GENERATED ALWAYS AS (a) VIRTUAL,
                    d INT GENERATED ALWAYS AS (a - 1) UNIQUE
                )
                SQL,
            (new SqlPrinter())->print($create),
        );
    }

    public function testCreateTableLike(): void
    {
        $parser = TestParser::create();

        foreach (['CREATE TEMPORARY TABLE IF NOT EXISTS s.t LIKE u', 'CREATE TEMPORARY TABLE IF NOT EXISTS s.t (LIKE u)'] as $sql) {
            $like = $parser->parseSingleStatement($sql);

            self::assertInstanceOf(CreateTableLikeStatement::class, $like);
            self::assertSame(StatementKind::CreateTable, $like->kind);
            self::assertSame(['s.t', 'u'], [$like->table->getFullName(), $like->likeTable->getFullName()]);
            self::assertTrue($like->temporary);
            self::assertTrue($like->ifNotExists);
            self::assertFalse($like->isDdl());
            self::assertSame([$like->table, $like->likeTable], $like->find(TableName::class));
            self::assertSame('CREATE TEMPORARY TABLE IF NOT EXISTS s.t LIKE u', (new SqlPrinter())->print($like));
        }
    }

    public function testCreateTableLikeInStoredProgramHasItsOwnSourceText(): void
    {
        $procedure = TestParser::create()->parseSingleStatement('CREATE PROCEDURE p() BEGIN CREATE TABLE t LIKE u; CREATE TABLE v (LIKE u); END');

        self::assertSame(
            ['CREATE TABLE t LIKE u', 'CREATE TABLE v (LIKE u)'],
            array_map(static fn (CreateTableLikeStatement $like): string => $like->getSql(), $procedure->find(CreateTableLikeStatement::class)),
        );
    }

    public function testEachFormOfCreateTableIsTableCreationStatement(): void
    {
        $parser = TestParser::create();

        foreach (['CREATE TABLE t LIKE u', 'CREATE TABLE t (LIKE u)', 'CREATE TABLE t (a INT)', 'CREATE TABLE t SELECT 1'] as $sql) {
            $statement = $parser->parseSingleStatement($sql);

            self::assertInstanceOf(TableCreationStatement::class, $statement);
            self::assertSame('t', $statement->table->name);
            self::assertTrue($statement->isDdl());
        }
    }

    public function testCreateTableAsQuery(): void
    {
        $forms = [
            'SELECT 1 AS a' => null,
            'AS SELECT 1 AS a' => null,
            'IGNORE SELECT 1 AS a' => DuplicateHandling::Ignore,
            'REPLACE AS SELECT 1 AS a' => DuplicateHandling::Replace,
        ];

        foreach ($forms as $sql => $duplicateHandling) {
            $create = self::parseCreateTable("CREATE TABLE t (a INT) {$sql}");

            self::assertInstanceOf(CreateTableAsQuery::class, $create->asQuery);
            self::assertSame($sql, $create->asQuery->getSql());
            self::assertSame('SELECT 1 AS a', $create->asQuery->query->getSql());
            self::assertSame($duplicateHandling, $create->asQuery->duplicateHandling);
            self::assertSame([$create->asQuery->query], $create->find(QueryExpression::class));
        }

        self::assertNull(self::parseCreateTable('CREATE TABLE t (a INT)')->asQuery);
    }

    public function testPrintsHandBuiltStatements(): void
    {
        $table = new TableName(null, 't');
        $parsed = self::parseCreateTable('CREATE TABLE x (b INT AS (a + 1) STORED)')->getColumns()[0];
        self::assertNotNull($parsed->generated);
        $one = new Literal(LiteralType::Integer, '1', null);

        $create = new CreateTableStatement(
            $table,
            temporary: false,
            ifNotExists: false,
            elements: [
                self::createColumn('a', null),
                self::createColumn('b', new GeneratedColumn($parsed->generated->expression, GeneratedColumnStorage::Virtual)),
                new IndexDefinition(IndexKind::Unique, 'c', null, [new IndexPart('a', null, null, null)], IndexType::Hash, null, null, null, null, null, null),
                new ForeignKeyDefinition(null, 'f', [new KeyColumn('a', null, null)], new ReferenceDefinition(new TableName(null, 'u'), ['id'], null, null, null)),
                new CheckDefinition('d', $one, enforced: false),
                new CheckDefinition(null, $one, enforced: null),
            ],
            options: [],
            partitioning: null,
            asQuery: null,
        );

        self::assertSame(
            <<<'SQL'
                CREATE TABLE t (
                    a INT,
                    b INT GENERATED ALWAYS AS (a + 1) VIRTUAL,
                    CONSTRAINT c UNIQUE INDEX (a) USING HASH,
                    FOREIGN KEY f (a) REFERENCES u (id),
                    CONSTRAINT d CHECK (1) NOT ENFORCED,
                    CHECK (1)
                )
                SQL,
            (new SqlPrinter())->print($create),
        );

        $like = new CreateTableLikeStatement($table, temporary: true, ifNotExists: false, likeTable: new TableName('s', 'u'));
        self::assertSame('CREATE TEMPORARY TABLE t LIKE s.u', (new SqlPrinter(options: TestParser::createOptions()))->print($like));

        $alter = new AlterTableStatement(
            $table,
            [new AddColumn(self::createColumn('c', null), null), new AlterCheck('d', enforced: true), new AlterConstraint('e', enforced: false)],
            [],
            null,
            null,
            null,
            null,
        );
        self::assertSame("ALTER TABLE t\n    ADD COLUMN c INT,\n    ALTER CHECK d ENFORCED,\n    ALTER CONSTRAINT e NOT ENFORCED", (new SqlPrinter(options: TestParser::createOptions()))->print($alter));
    }

    private static function createColumn(
        string $name,
        ?GeneratedColumn $generated,
    ): ColumnDefinition
    {
        return new ColumnDefinition(
            $name,
            new DataType('INT', [], [], [], null),
            nullability: null,
            default: null,
            overriddenDefaults: [],
            onUpdate: null,
            autoIncrement: false,
            serialDefaultValue: false,
            primaryKey: false,
            uniqueKey: false,
            comment: null,
            collation: null,
            columnFormat: null,
            storage: null,
            srid: null,
            visible: null,
            notSecondary: false,
            engineAttribute: null,
            secondaryEngineAttribute: null,
            generated: $generated,
            checks: [],
            reference: null,
        );
    }

    private static function parseCreateTable(string $sql): CreateTableStatement
    {
        $statement = TestParser::create()->parseSingleStatement($sql);
        self::assertInstanceOf(CreateTableStatement::class, $statement);

        return $statement;
    }

}
