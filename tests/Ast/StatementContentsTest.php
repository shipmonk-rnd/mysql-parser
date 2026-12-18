<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\CurrentUser;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Ddl\AlterViewStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateViewStatement;
use ShipMonk\MySqlParser\Ast\Ddl\SqlSecurity;
use ShipMonk\MySqlParser\Ast\Ddl\ViewAlgorithm;
use ShipMonk\MySqlParser\Ast\Ddl\ViewCheckOption;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Query\SelectItem;
use ShipMonk\MySqlParser\Ast\Statement\CallStatement;
use ShipMonk\MySqlParser\Ast\Statement\ExplainForConnectionStatement;
use ShipMonk\MySqlParser\Ast\Statement\ExplainStatement;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\UpdateStatement;
use ShipMonk\MySqlParser\MySqlParser;
use function array_map;
use function array_slice;
use function is_subclass_of;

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
        yield ['DO ?, t.*', 1];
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

        $json = $parser->parseSingleStatement("EXPLAIN FORMAT = 'json' SELECT 1");
        self::assertInstanceOf(ExplainStatement::class, $json);
        self::assertSame('JSON', $json->format);

        $table = $parser->parseSingleStatement("DESCRIBE db.t 'a%'");
        self::assertInstanceOf(GenericStatement::class, $table);
        self::assertSame(StatementKind::Describe, $table->kind);
        self::assertSame(['db.t', "'a%'"], array_map(static fn (Node $part): string => $part->getSql(), $table->getChildren()));

        $connection = $parser->parseSingleStatement('EXPLAIN ANALYZE FORMAT = tree FOR CONNECTION 0x10');
        self::assertInstanceOf(ExplainForConnectionStatement::class, $connection);
        self::assertSame(StatementKind::Explain, $connection->kind);
        self::assertTrue($connection->analyze);
        self::assertSame('TREE', $connection->format);
        self::assertSame(LiteralType::Hexadecimal, $connection->connection->type);
        self::assertSame('0x10', $connection->connection->value);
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
        self::assertInstanceOf(AccountName::class, $create->definer);
        self::assertSame('root', $create->definer->user);
        self::assertSame('localhost', $create->definer->host);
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
        self::assertInstanceOf(CurrentUser::class, $alter->definer);
        self::assertNull($alter->security);
        self::assertSame([], $alter->columns);
        self::assertSame(ViewCheckOption::Local, $alter->checkOption);

        $plain = $parser->parseSingleStatement('CREATE VIEW v AS SELECT 1');
        self::assertInstanceOf(CreateViewStatement::class, $plain);
        self::assertFalse($plain->orReplace);
        self::assertNull($plain->definer);
        self::assertNull($plain->checkOption);
    }

    #[DataProvider('provideAccounts')]
    public function testAccountIsDecoded(
        string $account,
        ?string $user,
        ?string $host,
    ): void
    {
        $statement = (new MySqlParser())->parseSingleStatement("CREATE DEFINER = {$account} VIEW v AS SELECT 1");
        self::assertInstanceOf(CreateViewStatement::class, $statement);

        if ($user === null) {
            self::assertInstanceOf(CurrentUser::class, $statement->definer);
        } else {
            self::assertInstanceOf(AccountName::class, $statement->definer);
            self::assertSame([$user, $host], [$statement->definer->user, $statement->definer->host]);
        }
        self::assertSame($account, $statement->definer->getSql());
    }

    /**
     * @return iterable<array{string, string|null, string|null}>
     */
    public static function provideAccounts(): iterable
    {
        yield ['root', 'root', null];
        yield ['root@localhost', 'root', 'localhost'];
        yield ['root@', 'root', ''];
        yield ["'app'@'%'", 'app', '%'];
        yield ['`a``b`@`h`', 'a`b', 'h'];
        yield ['"a"@"h.example.com"', 'a', 'h.example.com'];
        yield ["'it''s'@'a\\'b'", "it's", "a'b"];
        yield ['root@127.0.0.1', 'root', '127.0.0.1'];
        yield ['`CURRENT_USER`', 'CURRENT_USER', null];
        yield ['CURRENT_USER', null, null];
        yield ['current_user ( )', null, null];
    }

    public function testRoutinesTriggersAndEventsKeepTheirDefiner(): void
    {
        $parser = new MySqlParser();
        $statements = $parser->parse(
            'CREATE DEFINER = a@h PROCEDURE p() SELECT 1;
            CREATE DEFINER = b FUNCTION f() RETURNS INT RETURN 1;
            CREATE DEFINER = c TRIGGER g BEFORE INSERT ON t FOR EACH ROW SET NEW.a = 1;
            CREATE DEFINER = d EVENT e ON SCHEDULE EVERY 1 DAY DO SELECT 1;
            ALTER DEFINER = CURRENT_USER EVENT e ENABLE',
        );

        $definers = [];
        foreach ($statements as $statement) {
            foreach ($statement->find(Account::class) as $account) {
                $definers[] = $account->getSql();
            }
        }
        self::assertSame(['a@h', 'b', 'c', 'd', 'CURRENT_USER'], $definers);
    }

    public function testRoutineKeepsItsNameTypesAndBody(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement('CREATE FUNCTION db.f(a INT, b VARCHAR(5)) RETURNS DECIMAL(5, 2) DETERMINISTIC RETURN a');

        self::assertInstanceOf(GenericStatement::class, $statement);
        self::assertSame(StatementKind::CreateFunction, $statement->kind);
        self::assertSame(['db.f'], array_map(static fn (QualifiedName $name): string => $name->getFullName(), $statement->find(QualifiedName::class)));
        self::assertSame(['INT', 'VARCHAR', 'DECIMAL'], array_map(static fn (DataType $type): string => $type->name, $statement->find(DataType::class)));
        self::assertSame(['RETURN a'], array_map(static fn (Statement $body): string => $body->getSql(), $statement->find(GenericStatement::class) === [$statement] ? [] : array_slice($statement->find(Statement::class), 1)));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideVariables')]
    public function testVariablesAreNodes(
        string $sql,
        string $class,
        array $expected,
    ): void
    {
        $statement = (new MySqlParser())->parseSingleStatement($sql);
        self::assertTrue(is_subclass_of($class, Node::class));

        self::assertSame($expected, array_map(static fn (Node $node): string => $node->getSql(), $statement->find($class)));
    }

    /**
     * @return iterable<array{string, class-string<Node>, list<string>}>
     */
    public static function provideVariables(): iterable
    {
        yield ['SET @a = @b + 1, @c := 2, sql_mode = DEFAULT', UserVariable::class, ['@a', '@b', '@c']];
        yield ['SET GLOBAL y = 1, @@session.z = 2, PERSIST_ONLY w = ON', SystemVariable::class, ['GLOBAL y', '@@session.z', 'PERSIST_ONLY w']];
        yield ['CREATE TRIGGER g BEFORE INSERT ON t FOR EACH ROW SET NEW.a = 1, x = 2', Identifier::class, ['NEW.a', 'x']];
        yield ['EXECUTE s USING @a, @b', UserVariable::class, ['@a', '@b']];
        yield ['PREPARE s FROM @q', UserVariable::class, ['@q']];
        yield ["PREPARE s FROM 'SELECT 1'", Literal::class, ["'SELECT 1'"]];
        yield ['GET DIAGNOSTICS CONDITION @n @a = MYSQL_ERRNO, @b = MESSAGE_TEXT', UserVariable::class, ['@n', '@a', '@b']];
        yield ["SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = @m, TABLE_NAME = NULL, SCHEMA_NAME = @@s", Expression::class, ['@m', 'NULL', '@@s']];
        yield ['DO t.*, 1 AS a', SelectItem::class, ['t.*', '1 AS a']];
    }

    public function testSetVariableNames(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement('SET GLOBAL hot.key_buffer_size = 1, @@session.z = 2');

        self::assertSame(['GLOBAL.hot.key_buffer_size', 'session.z'], array_map(static fn (SystemVariable $variable): string => $variable->name, $statement->find(SystemVariable::class)));
    }

    public function testUncheckedStatementHasNoParts(): void
    {
        $statement = (new MySqlParser())->parseSingleStatement("SHOW TABLES LIKE 'a%'");

        self::assertInstanceOf(GenericStatement::class, $statement);
        self::assertFalse($statement->isChecked);
        self::assertSame([], $statement->parts);
    }

}
