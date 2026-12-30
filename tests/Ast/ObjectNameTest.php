<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\AccountManagement\ObjectPrivilegeLevel;
use ShipMonk\MySqlParser\Ast\ObjectName;
use ShipMonk\MySqlParser\Ast\Query\NamedTable;
use ShipMonk\MySqlParser\Ast\Show\ShowCreateStatement;
use ShipMonk\MySqlParser\Ast\StoredProgramName;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class ObjectNameTest extends TestCase
{

    /**
     * @param list<string> $tables
     * @param list<string> $storedPrograms
     */
    #[DataProvider('provideNames')]
    public function testFindReturnsEveryName(
        string $sql,
        array $tables,
        array $storedPrograms = [],
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement($sql);

        self::assertSame($tables, self::getFullNames($statement->find(TableName::class)));
        self::assertSame($storedPrograms, self::getFullNames($statement->find(StoredProgramName::class)));
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string>, 2?: list<string>}>
     */
    public static function provideNames(): iterable
    {
        yield 'INSERT ... SELECT' => ['INSERT INTO s.t (a) SELECT a FROM u JOIN v ON u.id = v.id', ['s.t', 'u', 'v']];
        yield 'UPDATE' => ['UPDATE t SET a = 1', ['t']];
        yield 'single-table DELETE' => ['DELETE FROM s.t WHERE a IN (SELECT a FROM u)', ['s.t', 'u']];
        yield 'multi-table DELETE' => ['DELETE t, s.u FROM t JOIN s.u USING (id)', ['t', 's.u', 't', 's.u']];
        yield 'multi-table DELETE with an alias' => ['DELETE x FROM t AS x', ['x', 't']];
        yield 'ALTER TABLE' => ['ALTER TABLE s.t ADD FOREIGN KEY (a) REFERENCES u (id), RENAME TO v', ['s.t', 'u', 'v']];
        yield 'CREATE TABLE ... LIKE' => ['CREATE TABLE s.t LIKE u', ['s.t', 'u']];
        yield 'REFERENCES' => ['CREATE TABLE t (a INT REFERENCES u (id), FOREIGN KEY (a) REFERENCES s.v (id))', ['t', 'u', 's.v']];
        yield 'common table expression' => ['WITH x AS (SELECT a FROM t) SELECT a FROM x', ['t', 'x']];
        yield 'FOR UPDATE OF an alias' => ['SELECT * FROM t AS x FOR UPDATE OF x', ['t', 'x']];
        yield 'FOR SHARE OF' => ['SELECT * FROM t FOR SHARE OF t', ['t', 't']];
        yield 'column reference' => ['SELECT t.a, t.* FROM u', ['u']];
        yield 'SHOW COLUMNS ... FROM database' => ['SHOW COLUMNS FROM t FROM s', ['t']];
        yield 'CREATE VIEW' => ['CREATE VIEW s.v AS SELECT a FROM t', ['s.v', 't']];
        yield 'DROP VIEW' => ['DROP VIEW s.v, w', ['s.v', 'w']];
        yield 'LOCK TABLES' => ['LOCK TABLES s.t AS x READ, u WRITE', ['s.t', 'u']];
        yield 'DESCRIBE' => ['DESCRIBE s.t', ['s.t']];
        yield 'stored function call' => ['SELECT s.f(1) FROM t', ['t']];
        yield 'CALL' => ['CALL s.p(1)', [], ['s.p']];
        yield 'CREATE PROCEDURE' => ['CREATE PROCEDURE s.p() SELECT 1 FROM t', ['t'], ['s.p']];
        yield 'CREATE FUNCTION' => ['CREATE FUNCTION s.f() RETURNS INT RETURN (SELECT COUNT(*) FROM t)', ['t'], ['s.f']];
        yield 'CREATE TRIGGER' => ['CREATE TRIGGER s.g BEFORE INSERT ON s.t FOR EACH ROW DELETE FROM u', ['s.t', 'u'], ['s.g']];
        yield 'CREATE EVENT' => ['CREATE EVENT s.e ON SCHEDULE EVERY 1 DAY DO DELETE FROM t', ['t'], ['s.e']];
        yield 'ALTER EVENT ... RENAME TO' => ['ALTER EVENT s.e RENAME TO s.e2', [], ['s.e', 's.e2']];
        yield 'ALTER PROCEDURE' => ["ALTER PROCEDURE s.p COMMENT 'x'", [], ['s.p']];
        yield 'ALTER FUNCTION' => ["ALTER FUNCTION s.f COMMENT 'x'", [], ['s.f']];
        yield 'DROP PROCEDURE' => ['DROP PROCEDURE s.p', [], ['s.p']];
        yield 'DROP FUNCTION' => ['DROP FUNCTION s.f', [], ['s.f']];
        yield 'DROP TRIGGER' => ['DROP TRIGGER s.g', [], ['s.g']];
        yield 'DROP EVENT' => ['DROP EVENT s.e', [], ['s.e']];
        yield 'SHOW ... CODE' => ['SHOW PROCEDURE CODE s.p', [], ['s.p']];
    }

    public function testFindObjectNameReturnsBothClasses(): void
    {
        $statement = TestParser::create()->parseSingleStatement('CREATE TRIGGER s.g BEFORE INSERT ON s.t FOR EACH ROW DELETE FROM u');
        $names = $statement->find(ObjectName::class);

        self::assertSame(['s.g', 's.t', 'u'], self::getFullNames($names));
        self::assertSame(
            [StoredProgramName::class, TableName::class, TableName::class],
            array_map(static fn (ObjectName $name): string => $name::class, $names),
        );
    }

    public function testNamedTableHoldsTableName(): void
    {
        $statement = TestParser::create()->parseSingleStatement('SELECT * FROM s.t AS x');
        $namedTable = $statement->find(NamedTable::class)[0];

        self::assertSame('s.t', $namedTable->table->getFullName());
        self::assertSame('x', $namedTable->alias);
    }

    /**
     * @param class-string<ObjectName> $class
     */
    #[DataProvider('provideShowCreate')]
    public function testShowCreateNameClassDependsOnObject(
        string $sql,
        string $class,
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement($sql);

        self::assertInstanceOf(ShowCreateStatement::class, $statement);
        self::assertInstanceOf($class, $statement->name);
        self::assertSame('s.x', $statement->name->getFullName());
    }

    /**
     * @return iterable<string, array{string, class-string<ObjectName>}>
     */
    public static function provideShowCreate(): iterable
    {
        yield 'TABLE' => ['SHOW CREATE TABLE s.x', TableName::class];
        yield 'VIEW' => ['SHOW CREATE VIEW s.x', TableName::class];
        yield 'PROCEDURE' => ['SHOW CREATE PROCEDURE s.x', StoredProgramName::class];
        yield 'FUNCTION' => ['SHOW CREATE FUNCTION s.x', StoredProgramName::class];
        yield 'TRIGGER' => ['SHOW CREATE TRIGGER s.x', StoredProgramName::class];
        yield 'EVENT' => ['SHOW CREATE EVENT s.x', StoredProgramName::class];
    }

    /**
     * @param class-string<ObjectName> $class
     */
    #[DataProvider('providePrivilegeObjects')]
    public function testPrivilegeObjectClassDependsOnObjectType(
        string $sql,
        string $class,
        string $fullName,
    ): void
    {
        $level = TestParser::create()->parseSingleStatement($sql)->find(ObjectPrivilegeLevel::class)[0];

        self::assertInstanceOf($class, $level->object);
        self::assertSame($fullName, $level->object->getFullName());
    }

    /**
     * @return iterable<string, array{string, class-string<ObjectName>, string}>
     */
    public static function providePrivilegeObjects(): iterable
    {
        yield 'no object type' => ['GRANT SELECT ON t TO u', TableName::class, 't'];
        yield 'TABLE' => ['GRANT SELECT ON TABLE s.t TO u', TableName::class, 's.t'];
        yield 'PROCEDURE' => ['GRANT EXECUTE ON PROCEDURE s.p TO u', StoredProgramName::class, 's.p'];
        yield 'FUNCTION' => ['REVOKE EXECUTE ON FUNCTION f FROM u', StoredProgramName::class, 'f'];
    }

    /**
     * @param list<ObjectName> $names
     * @return list<string>
     */
    private static function getFullNames(array $names): array
    {
        return array_map(static fn (ObjectName $name): string => $name->getFullName(), $names);
    }

}
