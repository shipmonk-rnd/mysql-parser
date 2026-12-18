<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Ddl\AlterViewStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateViewStatement;
use ShipMonk\MySqlParser\Ast\Ddl\SqlSecurity;
use ShipMonk\MySqlParser\Ast\Ddl\ViewAlgorithm;
use ShipMonk\MySqlParser\Ast\Ddl\ViewCheckOption;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Statement\CallStatement;
use ShipMonk\MySqlParser\Ast\Statement\ExplainStatement;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\UpdateStatement;
use ShipMonk\MySqlParser\MySqlParser;
use function array_map;

final class StatementContentsTest extends TestCase
{

    #[DataProvider('providePlaceholders')]
    public function testFindsPlaceholdersInEachCheckedStatement(
        string $sql,
        int $count,
    ): void
    {
        self::assertCount($count, (new MySqlParser())->parseSingleStatement($sql)->find(Placeholder::class));
    }

    /**
     * @return iterable<array{string, int}>
     */
    public static function providePlaceholders(): iterable
    {
        yield ['CALL p(?, :b)', 2];
        yield ['EXPLAIN SELECT * FROM t WHERE a = ?', 1];
        yield ['DESCRIBE UPDATE t SET a = ?', 1];
        yield ['SET @a = ?, sql_mode = ?, NAMES utf8mb4', 2];
        yield ['DO SLEEP(?), ? + 1', 2];
        yield ['KILL ?', 1];
        yield ['CREATE VIEW v AS SELECT * FROM t WHERE a = ?', 1];
        yield ['ALTER VIEW v AS SELECT ?', 1];
        yield ['CREATE TRIGGER g BEFORE INSERT ON t FOR EACH ROW BEGIN IF ? THEN SET NEW.a = ?; END IF; END', 2];
        yield ['CREATE PROCEDURE p() BEGIN DECLARE x INT DEFAULT ?; WHILE x < ? DO SELECT ?; END WHILE; END', 3];
        yield ['CREATE EVENT e ON SCHEDULE AT ? DO DELETE FROM t WHERE a < ?', 2];
        yield ['CREATE FUNCTION f(a INT) RETURNS INT RETURN a + ?', 1];
    }

    public function testExplainHoldsTheExplainedStatement(): void
    {
        $parser = new MySqlParser();

        $explain = $parser->parseSingleStatement('EXPLAIN ANALYZE FORMAT = TREE SELECT 1');
        self::assertInstanceOf(ExplainStatement::class, $explain);
        self::assertTrue($explain->analyze);
        self::assertSame('TREE', $explain->format);
        self::assertInstanceOf(SelectStatement::class, $explain->statement);
        self::assertSame('SELECT 1', $explain->statement->getSql());
        self::assertTrue($explain->returnsRowset());

        $describe = $parser->parseSingleStatement('DESC UPDATE t SET a = 1');
        self::assertInstanceOf(ExplainStatement::class, $describe);
        self::assertFalse($describe->analyze);
        self::assertNull($describe->format);
        self::assertInstanceOf(UpdateStatement::class, $describe->statement);

        $table = $parser->parseSingleStatement('DESCRIBE db.t a');
        self::assertInstanceOf(GenericStatement::class, $table);
        self::assertSame(StatementKind::Describe, $table->kind);
        self::assertSame(['db.t'], array_map(static fn (Node $part): string => $part->getSql(), $table->parts));

        $connection = $parser->parseSingleStatement('EXPLAIN FOR CONNECTION 5');
        self::assertInstanceOf(GenericStatement::class, $connection);
        self::assertSame(StatementKind::Explain, $connection->kind);
        self::assertSame([], $connection->parts);
    }

    public function testCallHoldsProcedureAndArguments(): void
    {
        $call = (new MySqlParser())->parseSingleStatement('CALL db.p(1, @x)');

        self::assertInstanceOf(CallStatement::class, $call);
        self::assertSame('db.p', $call->procedure->getFullName());
        self::assertSame(['1', '@x'], array_map(static fn (Node $argument): string => $argument->getSql(), $call->arguments));
        self::assertTrue($call->returnsRowset());
        self::assertFalse($call->isDdl());

        $withoutParentheses = (new MySqlParser())->parseSingleStatement('CALL p');
        self::assertInstanceOf(CallStatement::class, $withoutParentheses);
        self::assertSame([], $withoutParentheses->arguments);
    }

    public function testViewHoldsItsDefinition(): void
    {
        $parser = new MySqlParser();

        $create = $parser->parseSingleStatement(
            "CREATE OR REPLACE ALGORITHM = MERGE DEFINER = 'root'@'localhost' SQL SECURITY INVOKER VIEW db.v (a, b) AS SELECT a, b FROM t WITH CHECK OPTION",
        );
        self::assertInstanceOf(CreateViewStatement::class, $create);
        self::assertTrue($create->orReplace);
        self::assertSame(ViewAlgorithm::Merge, $create->algorithm);
        self::assertSame("'root'@'localhost'", $create->definer);
        self::assertSame(SqlSecurity::Invoker, $create->security);
        self::assertSame('db.v', $create->view->getFullName());
        self::assertSame(['a', 'b'], $create->columns);
        self::assertSame('SELECT a, b FROM t', $create->query->getSql());
        self::assertSame(ViewCheckOption::Cascaded, $create->checkOption);
        self::assertTrue($create->isDdl());

        $alter = $parser->parseSingleStatement('ALTER DEFINER = CURRENT_USER() VIEW v AS SELECT 2 WITH LOCAL CHECK OPTION');
        self::assertInstanceOf(AlterViewStatement::class, $alter);
        self::assertSame(StatementKind::AlterView, $alter->kind);
        self::assertNull($alter->algorithm);
        self::assertSame('CURRENT_USER()', $alter->definer);
        self::assertNull($alter->security);
        self::assertSame([], $alter->columns);
        self::assertSame(ViewCheckOption::Local, $alter->checkOption);

        $plain = $parser->parseSingleStatement('CREATE VIEW v AS SELECT 1');
        self::assertInstanceOf(CreateViewStatement::class, $plain);
        self::assertFalse($plain->orReplace);
        self::assertNull($plain->definer);
        self::assertNull($plain->checkOption);
    }

    public function testRoutineKeepsItsNameTypesAndBody(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement('CREATE FUNCTION db.f(a INT, b VARCHAR(5)) RETURNS DECIMAL(5, 2) DETERMINISTIC RETURN a');

        self::assertInstanceOf(GenericStatement::class, $statement);
        self::assertSame(StatementKind::CreateFunction, $statement->kind);
        self::assertInstanceOf(QualifiedName::class, $statement->parts[0]);
        self::assertSame(['INT', 'VARCHAR', 'DECIMAL'], array_map(static fn (DataType $type): string => $type->name, $statement->find(DataType::class)));
        self::assertSame('RETURN a', $statement->parts[4]->getSql());
    }

    public function testUncheckedStatementHasNoParts(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement('SHOW TABLES LIKE ?');

        self::assertInstanceOf(GenericStatement::class, $statement);
        self::assertFalse($statement->isChecked);
        self::assertSame([], $statement->parts);
    }

}
