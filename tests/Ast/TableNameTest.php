<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\AccountManagement\ObjectPrivilegeLevel;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Query\NamedTable;
use ShipMonk\MySqlParser\Ast\Show\ShowCreateStatement;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\MySqlParser;
use function array_map;

final class TableNameTest extends TestCase
{

    /**
     * @param list<string> $tables
     */
    #[DataProvider('provideTables')]
    public function testFindReturnsEveryTableName(
        string $sql,
        array $tables,
    ): void
    {
        $statement = (new MySqlParser())->parseSingleStatement($sql);

        self::assertSame($tables, self::getFullNames($statement->find(TableName::class)));
        self::assertSame([], $statement->find(QualifiedName::class));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideTables(): iterable
    {
        yield 'INSERT ... SELECT' => ['INSERT INTO s.t (a) SELECT a FROM u JOIN v ON u.id = v.id', ['s.t', 'u', 'v']];
        yield 'single-table DELETE' => ['DELETE FROM s.t WHERE a IN (SELECT a FROM u)', ['s.t', 'u']];
        yield 'multi-table DELETE' => ['DELETE t, s.u FROM t JOIN s.u USING (id)', ['t', 's.u', 't', 's.u']];
        yield 'multi-table DELETE with an alias' => ['DELETE x FROM t AS x', ['x', 't']];
        yield 'ALTER TABLE' => ['ALTER TABLE s.t ADD FOREIGN KEY (a) REFERENCES u (id), RENAME TO v', ['s.t', 'u', 'v']];
        yield 'CREATE TABLE ... LIKE' => ['CREATE TABLE s.t LIKE u', ['s.t', 'u']];
        yield 'REFERENCES' => ['CREATE TABLE t (a INT REFERENCES u (id), FOREIGN KEY (a) REFERENCES s.v (id))', ['t', 'u', 's.v']];
        yield 'common table expression' => ['WITH x AS (SELECT a FROM t) SELECT a FROM x', ['t', 'x']];
        yield 'FOR UPDATE OF an alias' => ['SELECT * FROM t AS x FOR UPDATE OF x', ['t', 'x']];
        yield 'view' => ['CREATE VIEW s.v AS SELECT a FROM t', ['s.v', 't']];
    }

    public function testNamedTableHoldsTableName(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement('SELECT * FROM s.t AS x');
        $namedTable = $statement->find(NamedTable::class)[0];

        self::assertSame('s.t', $namedTable->table->getFullName());
        self::assertSame('x', $namedTable->alias);
    }

    public function testRoutineNameIsQualifiedName(): void
    {
        $parser = new MySqlParser();

        $call = $parser->parseSingleStatement('CALL s.p(1)');
        self::assertSame([], $call->find(TableName::class));
        self::assertSame(['s.p'], self::getFullNames($call->find(QualifiedName::class)));

        $trigger = $parser->parseSingleStatement('CREATE TRIGGER s.tr BEFORE INSERT ON s.t FOR EACH ROW SET @a = 1');
        self::assertSame(['s.tr'], self::getFullNames($trigger->find(QualifiedName::class)));
        self::assertSame(['s.t'], self::getFullNames($trigger->find(TableName::class)));
    }

    /**
     * @param class-string<TableName|QualifiedName> $class
     */
    #[DataProvider('provideShowCreate')]
    public function testShowCreateNameClassDependsOnObject(
        string $sql,
        string $class,
    ): void
    {
        $statement = (new MySqlParser())->parseSingleStatement($sql);

        self::assertInstanceOf(ShowCreateStatement::class, $statement);
        self::assertInstanceOf($class, $statement->name);
        self::assertSame('s.x', $statement->name->getFullName());
    }

    /**
     * @return iterable<string, array{string, class-string<TableName|QualifiedName>}>
     */
    public static function provideShowCreate(): iterable
    {
        yield 'TABLE' => ['SHOW CREATE TABLE s.x', TableName::class];
        yield 'VIEW' => ['SHOW CREATE VIEW s.x', TableName::class];
        yield 'PROCEDURE' => ['SHOW CREATE PROCEDURE s.x', QualifiedName::class];
        yield 'FUNCTION' => ['SHOW CREATE FUNCTION s.x', QualifiedName::class];
        yield 'TRIGGER' => ['SHOW CREATE TRIGGER s.x', QualifiedName::class];
        yield 'EVENT' => ['SHOW CREATE EVENT s.x', QualifiedName::class];
    }

    /**
     * @param class-string<TableName|QualifiedName> $class
     */
    #[DataProvider('providePrivilegeObjects')]
    public function testPrivilegeObjectClassDependsOnObjectType(
        string $sql,
        string $class,
        string $fullName,
    ): void
    {
        $level = (new MySqlParser())->parseSingleStatement($sql)->find(ObjectPrivilegeLevel::class)[0];

        self::assertInstanceOf($class, $level->object);
        self::assertSame($fullName, $level->object->getFullName());
    }

    /**
     * @return iterable<string, array{string, class-string<TableName|QualifiedName>, string}>
     */
    public static function providePrivilegeObjects(): iterable
    {
        yield 'no object type' => ['GRANT SELECT ON t TO u', TableName::class, 't'];
        yield 'TABLE' => ['GRANT SELECT ON TABLE s.t TO u', TableName::class, 's.t'];
        yield 'PROCEDURE' => ['GRANT EXECUTE ON PROCEDURE s.p TO u', QualifiedName::class, 's.p'];
        yield 'FUNCTION' => ['REVOKE EXECUTE ON FUNCTION f FROM u', QualifiedName::class, 'f'];
    }

    /**
     * @param list<TableName|QualifiedName> $names
     * @return list<string>
     */
    private static function getFullNames(array $names): array
    {
        return array_map(static fn (TableName|QualifiedName $name): string => $name->getFullName(), $names);
    }

}
