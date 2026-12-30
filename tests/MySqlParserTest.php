<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\DataTypeAttribute;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddForeignKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterConstraint;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ChangeColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ConvertToCharset;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropConstraint;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropForeignKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\DropPrimaryKey;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordActionKind;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ModifyColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameIndex;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameTable;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnVisibility;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetTableOption;
use ShipMonk\MySqlParser\Ast\Ddl\AlterAlgorithm;
use ShipMonk\MySqlParser\Ast\Ddl\AlterLock;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CheckDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\CreateIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableLikeStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DropBehavior;
use ShipMonk\MySqlParser\Ast\Ddl\DropIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DropTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DuplicateHandling;
use ShipMonk\MySqlParser\Ast\Ddl\ForeignKeyDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\GeneratedColumnStorage;
use ShipMonk\MySqlParser\Ast\Ddl\IndexDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\IndexKind;
use ShipMonk\MySqlParser\Ast\Ddl\IndexPart;
use ShipMonk\MySqlParser\Ast\Ddl\IndexType;
use ShipMonk\MySqlParser\Ast\Ddl\ReferenceAction;
use ShipMonk\MySqlParser\Ast\Ddl\RenameTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Ddl\TableOptionValueKind;
use ShipMonk\MySqlParser\Ast\Ddl\TruncateTableStatement;
use ShipMonk\MySqlParser\Ast\Expression\AggregateFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\Assignment;
use ShipMonk\MySqlParser\Ast\Expression\Asterisk;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperator;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\FunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\Parenthesized;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Expression\PlainFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperation;
use ShipMonk\MySqlParser\Ast\Query\DerivedTable;
use ShipMonk\MySqlParser\Ast\Query\JoinedTable;
use ShipMonk\MySqlParser\Ast\Query\JoinType;
use ShipMonk\MySqlParser\Ast\Query\NamedTable;
use ShipMonk\MySqlParser\Ast\Query\ParenthesizedTableReference;
use ShipMonk\MySqlParser\Ast\Query\SelectItem;
use ShipMonk\MySqlParser\Ast\Query\SelectOption;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Query\SetOperation;
use ShipMonk\MySqlParser\Ast\Query\SetOperator;
use ShipMonk\MySqlParser\Ast\Query\SetQuantifier;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;
use ShipMonk\MySqlParser\Ast\Query\TableReference;
use ShipMonk\MySqlParser\Ast\Statement\DeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\DmlOption;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\UpdateStatement;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_map;
use function implode;
use function preg_replace;
use function str_repeat;
use function str_replace;

final class MySqlParserTest extends TestCase
{

    public function testStatementsKeepTheirSourceText(): void
    {
        $statements = TestParser::create()->parse("  SELECT 1 /* one */ ;\n;; -- nothing\nUPDATE t SET a = :value WHERE b = ?;\n# end");

        self::assertCount(2, $statements);
        self::assertSame('SELECT 1 /* one */', $statements[0]->getSql());
        self::assertSame("-- nothing\nUPDATE t SET a = :value WHERE b = ?", $statements[1]->getSql());
    }

    public function testStatementTextKeepsVersionCommentsComplete(): void
    {
        $sql = '/*!50003 CREATE */ /*!50017 DEFINER=`root`@`localhost` */ /*!50003 TRIGGER g BEFORE INSERT ON t FOR EACH ROW SET NEW.a = 1 */';
        $statements = TestParser::create()->parse("{$sql};\nALTER TABLE t ADD COLUMN a INT /*!80023 INVISIBLE */ ;");

        self::assertCount(2, $statements);
        self::assertSame($sql, $statements[0]->getSql());
        self::assertSame(StatementKind::CreateTrigger, $statements[0]->kind);
        self::assertSame('ALTER TABLE t ADD COLUMN a INT /*!80023 INVISIBLE */', $statements[1]->getSql());
    }

    public function testTextWithoutStatementGivesEmptyList(): void
    {
        self::assertSame([], TestParser::create()->parse(" ; /* comment */ ;\n-- comment"));
    }

    public function testParseSingleStatementRejectsMoreStatements(): void
    {
        self::assertSyntaxError(
            static function (): void {
                TestParser::create()->parseSingleStatement('SELECT 1; SELECT 2');
            },
            'expected one statement, got 2',
        );
    }

    public function testSyntaxErrorHasPosition(): void
    {
        try {
            TestParser::create()->parse("SELECT a\nFROM t\nWHERE (a = 1");
            self::fail('The statement is not valid.');
        } catch (SqlSyntaxException $e) {
            self::assertSame("Syntax error end of input at line 3, column 13: expected ')'.", $e->getMessage());
            self::assertSame(28, $e->offset);
            self::assertSame(3, $e->sqlLine);
            self::assertSame(13, $e->sqlColumn);
        }

        try {
            TestParser::create()->parse('SELECT a FROM t WHERE ORDER BY a');
            self::fail('The statement is not valid.');
        } catch (SqlSyntaxException $e) {
            self::assertSame("Syntax error near 'ORDER BY a' at line 1, column 23: expected expression.", $e->getMessage());
        }
    }

    public function testNullByteIsAcceptedOnlyAtTheEnd(): void
    {
        $statement = TestParser::create()->parseSingleStatement("SELECT 1\0;\n");

        self::assertSame(StatementKind::Select, $statement->kind);
        self::assertSyntaxError(static fn (): array => TestParser::create()->parse("SELECT\0 1"), 'unexpected character');
    }

    public function testSyntaxErrorShortensSourceText(): void
    {
        $parser = TestParser::create();
        $forty = str_repeat('ž', 40);

        self::assertSyntaxError(static fn (): array => $parser->parse("SELECT 1 a {$forty}"), "near '{$forty}' at");
        self::assertSyntaxError(static fn (): array => $parser->parse("SELECT 1 a {$forty}ž"), "near '" . str_repeat('ž', 39) . "…' at");
        self::assertSyntaxError(static fn (): array => $parser->parse("SELECT 1 a b \xFF" . str_repeat('x', 40)), "near 'b \xFF" . str_repeat('x', 36) . "…' at");
    }

    #[DataProvider('provideStatementKinds')]
    public function testStatementKind(
        string $sql,
        StatementKind $kind,
        bool $isDdl,
        bool $returnsRowset,
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement($sql);

        self::assertSame($kind, $statement->kind);
        self::assertSame($isDdl, $statement->isDdl());
        self::assertSame($returnsRowset, $statement->returnsRowset());
    }

    /**
     * @return iterable<string, array{string, StatementKind, bool, bool}>
     */
    public static function provideStatementKinds(): iterable
    {
        $ddl = true;
        $notDdl = false;
        $rowset = true;
        $noRowset = false;

        yield 'select' => ['SELECT 1', StatementKind::Select, $notDdl, $rowset];
        yield 'select into' => ['SELECT a INTO @a FROM t', StatementKind::Select, $notDdl, $noRowset];
        yield 'select trailing into' => ['SELECT a FROM t INTO OUTFILE \'f\'', StatementKind::Select, $notDdl, $noRowset];
        yield 'union into' => ['SELECT 1 UNION SELECT 2 INTO @a', StatementKind::Select, $notDdl, $noRowset];
        yield 'select into in parentheses' => ['(SELECT 1 INTO @a)', StatementKind::Select, $notDdl, $noRowset];
        yield 'union' => ['SELECT 1 UNION SELECT 2', StatementKind::Select, $notDdl, $rowset];
        yield 'with' => ['WITH c AS (SELECT 1) SELECT * FROM c', StatementKind::Select, $notDdl, $rowset];
        yield 'table' => ['TABLE t', StatementKind::Select, $notDdl, $rowset];
        yield 'values' => ['VALUES ROW(1)', StatementKind::Select, $notDdl, $rowset];
        yield 'insert' => ['INSERT INTO t VALUES (1)', StatementKind::Insert, $notDdl, $noRowset];
        yield 'replace' => ['REPLACE INTO t VALUES (1)', StatementKind::Replace, $notDdl, $noRowset];
        yield 'update' => ['UPDATE t SET a = 1', StatementKind::Update, $notDdl, $noRowset];
        yield 'with update' => ['WITH c AS (SELECT 1) UPDATE t SET a = 1', StatementKind::Update, $notDdl, $noRowset];
        yield 'delete' => ['DELETE FROM t', StatementKind::Delete, $notDdl, $noRowset];
        yield 'call' => ['CALL p()', StatementKind::Call, $notDdl, $rowset];
        yield 'do' => ['DO 1', StatementKind::Do, $notDdl, $noRowset];
        yield 'create table' => ['CREATE TABLE t (a INT)', StatementKind::CreateTable, $ddl, $noRowset];
        yield 'create temporary table' => ['CREATE TEMPORARY TABLE t (a INT)', StatementKind::CreateTable, $notDdl, $noRowset];
        yield 'alter table' => ['ALTER TABLE t ADD a INT', StatementKind::AlterTable, $ddl, $noRowset];
        yield 'drop table' => ['DROP TABLE t', StatementKind::DropTable, $ddl, $noRowset];
        yield 'rename table' => ['RENAME TABLE t TO u', StatementKind::RenameTable, $ddl, $noRowset];
        yield 'truncate' => ['TRUNCATE t', StatementKind::TruncateTable, $ddl, $noRowset];
        yield 'create index' => ['CREATE UNIQUE INDEX i ON t (a)', StatementKind::CreateIndex, $ddl, $noRowset];
        yield 'drop index' => ['DROP INDEX i ON t', StatementKind::DropIndex, $ddl, $noRowset];
        yield 'create database' => ['CREATE SCHEMA d', StatementKind::CreateDatabase, $ddl, $noRowset];
        yield 'alter database' => ['ALTER DATABASE d CHARACTER SET utf8mb4', StatementKind::AlterDatabase, $ddl, $noRowset];
        yield 'drop database' => ['DROP DATABASE d', StatementKind::DropDatabase, $ddl, $noRowset];
        yield 'create view' => ['CREATE OR REPLACE VIEW v AS SELECT 1', StatementKind::CreateView, $ddl, $noRowset];
        yield 'drop view' => ['DROP VIEW v', StatementKind::DropView, $ddl, $noRowset];
        yield 'create trigger' => ['CREATE TRIGGER g BEFORE INSERT ON t FOR EACH ROW SET NEW.a = 1', StatementKind::CreateTrigger, $ddl, $noRowset];
        yield 'drop trigger' => ['DROP TRIGGER IF EXISTS g', StatementKind::DropTrigger, $ddl, $noRowset];
        yield 'create function' => ['CREATE FUNCTION f() RETURNS INT RETURN 1', StatementKind::CreateFunction, $ddl, $noRowset];
        yield 'alter function' => ['ALTER FUNCTION f SQL SECURITY INVOKER', StatementKind::AlterFunction, $ddl, $noRowset];
        yield 'create procedure' => ['CREATE PROCEDURE p() BEGIN SELECT 1; SELECT 2; END', StatementKind::CreateProcedure, $ddl, $noRowset];
        yield 'create event' => ['CREATE EVENT e ON SCHEDULE EVERY 1 DAY DO DELETE FROM t', StatementKind::CreateEvent, $ddl, $noRowset];
        yield 'create tablespace' => ['CREATE TABLESPACE ts ADD DATAFILE \'f.ibd\'', StatementKind::CreateTablespace, $ddl, $noRowset];
        yield 'set' => ['SET FOREIGN_KEY_CHECKS = 0', StatementKind::SetVariable, $notDdl, $noRowset];
        yield 'show' => ['SHOW CREATE TABLE t', StatementKind::Show, $notDdl, $rowset];
        yield 'explain' => ['EXPLAIN SELECT 1', StatementKind::Explain, $notDdl, $rowset];
        yield 'describe' => ['DESCRIBE t', StatementKind::Describe, $notDdl, $rowset];
        yield 'help' => ['HELP \'select\'', StatementKind::Help, $notDdl, $rowset];
        yield 'handler read' => ['HANDLER t READ FIRST', StatementKind::Handler, $notDdl, $rowset];
        yield 'handler open' => ['HANDLER t OPEN', StatementKind::Handler, $notDdl, $noRowset];
        yield 'use' => ['USE d', StatementKind::Use, $notDdl, $noRowset];
        yield 'kill' => ['KILL 1', StatementKind::Kill, $notDdl, $noRowset];
        yield 'start transaction' => ['START TRANSACTION', StatementKind::StartTransaction, $notDdl, $noRowset];
        yield 'start transaction read only' => ['START TRANSACTION READ ONLY', StatementKind::StartTransaction, $notDdl, $noRowset];
        yield 'begin' => ['BEGIN', StatementKind::StartTransaction, $notDdl, $noRowset];
        yield 'begin work' => ['BEGIN WORK', StatementKind::StartTransaction, $notDdl, $noRowset];
        yield 'commit' => ['COMMIT', StatementKind::Commit, $notDdl, $noRowset];
        yield 'commit work' => ['COMMIT WORK', StatementKind::Commit, $notDdl, $noRowset];
        yield 'commit and chain' => ['COMMIT AND CHAIN', StatementKind::Commit, $notDdl, $noRowset];
        yield 'commit release' => ['COMMIT RELEASE', StatementKind::Commit, $notDdl, $noRowset];
        yield 'rollback' => ['ROLLBACK', StatementKind::Rollback, $notDdl, $noRowset];
        yield 'rollback and chain' => ['ROLLBACK WORK AND CHAIN', StatementKind::Rollback, $notDdl, $noRowset];
        yield 'rollback release' => ['ROLLBACK RELEASE', StatementKind::Rollback, $notDdl, $noRowset];
        yield 'savepoint' => ['SAVEPOINT sp', StatementKind::Savepoint, $notDdl, $noRowset];
        yield 'rollback to' => ['ROLLBACK TO sp', StatementKind::RollbackToSavepoint, $notDdl, $noRowset];
        yield 'rollback to savepoint' => ['ROLLBACK WORK TO SAVEPOINT sp', StatementKind::RollbackToSavepoint, $notDdl, $noRowset];
        yield 'release savepoint' => ['RELEASE SAVEPOINT sp', StatementKind::ReleaseSavepoint, $notDdl, $noRowset];
        yield 'set transaction' => ['SET TRANSACTION READ ONLY', StatementKind::SetTransaction, $notDdl, $noRowset];
        yield 'set autocommit' => ['SET autocommit = 0', StatementKind::SetVariable, $notDdl, $noRowset];
        yield 'lock tables' => ['LOCK TABLES t WRITE', StatementKind::LockTables, $notDdl, $noRowset];
        yield 'unlock tables' => ['UNLOCK TABLES', StatementKind::UnlockTables, $notDdl, $noRowset];
        yield 'lock instance' => ['LOCK INSTANCE FOR BACKUP', StatementKind::LockInstance, $notDdl, $noRowset];
        yield 'unlock instance' => ['UNLOCK INSTANCE', StatementKind::UnlockInstance, $notDdl, $noRowset];
        yield 'prepare' => ['PREPARE s FROM \'SELECT 1\'', StatementKind::Prepare, $notDdl, $noRowset];
        yield 'analyze' => ['ANALYZE TABLE t', StatementKind::AnalyzeTable, $notDdl, $rowset];
        yield 'grant' => ['GRANT SELECT ON *.* TO u', StatementKind::Grant, $notDdl, $noRowset];
        yield 'create user' => ['CREATE USER u', StatementKind::CreateUser, $notDdl, $noRowset];
        yield 'flush' => ['FLUSH TABLES', StatementKind::ServerAdministration, $notDdl, $noRowset];
        yield 'signal' => ['SIGNAL SQLSTATE \'45000\'', StatementKind::Signal, $notDdl, $noRowset];
        yield 'create temporary table select' => ['CREATE TEMPORARY TABLE t SELECT 1 AS a', StatementKind::CreateTable, $notDdl, $noRowset];
        yield 'drop temporary table' => ['DROP TEMPORARY TABLE IF EXISTS t', StatementKind::DropTable, $notDdl, $noRowset];
        yield 'import table' => ['IMPORT TABLE FROM \'t_*.sdi\'', StatementKind::ImportTable, $ddl, $noRowset];
        yield 'check table' => ['CHECK TABLE t, u EXTENDED', StatementKind::CheckTable, $notDdl, $rowset];
        yield 'checksum table' => ['CHECKSUM TABLE t QUICK', StatementKind::ChecksumTable, $notDdl, $rowset];
        yield 'optimize table' => ['OPTIMIZE LOCAL TABLE t', StatementKind::OptimizeTable, $notDdl, $rowset];
        yield 'repair table' => ['REPAIR TABLE t QUICK', StatementKind::RepairTable, $notDdl, $rowset];
        yield 'cache index' => ['CACHE INDEX t IN hot', StatementKind::CacheIndex, $notDdl, $rowset];
        yield 'load index' => ['LOAD INDEX INTO CACHE t IGNORE LEAVES', StatementKind::LoadIndex, $notDdl, $rowset];
        yield 'load data' => ['LOAD DATA INFILE \'/tmp/x\' INTO TABLE t', StatementKind::Load, $notDdl, $noRowset];
        yield 'xa recover' => ['XA RECOVER CONVERT XID', StatementKind::Xa, $notDdl, $rowset];
        yield 'xa start' => ['XA START \'x\'', StatementKind::Xa, $notDdl, $noRowset];
        yield 'xa commit' => ['XA COMMIT \'x\' ONE PHASE', StatementKind::Xa, $notDdl, $noRowset];
        yield 'xa rollback' => ['XA ROLLBACK \'x\'', StatementKind::Xa, $notDdl, $noRowset];
        yield 'execute' => ['EXECUTE s', StatementKind::Execute, $notDdl, $noRowset];
        yield 'create undo tablespace' => ['CREATE UNDO TABLESPACE ts ADD DATAFILE \'f.ibu\'', StatementKind::CreateTablespace, $ddl, $noRowset];
        yield 'alter tablespace' => ['ALTER TABLESPACE ts RENAME TO ts2', StatementKind::AlterTablespace, $ddl, $noRowset];
        yield 'alter undo tablespace' => ['ALTER UNDO TABLESPACE ts SET INACTIVE', StatementKind::AlterTablespace, $ddl, $noRowset];
        yield 'drop tablespace' => ['DROP TABLESPACE ts', StatementKind::DropTablespace, $ddl, $noRowset];
        yield 'drop undo tablespace' => ['DROP UNDO TABLESPACE ts', StatementKind::DropTablespace, $ddl, $noRowset];
        yield 'create logfile group' => ['CREATE LOGFILE GROUP g ADD UNDOFILE \'f\' ENGINE = NDB', StatementKind::CreateLogfileGroup, $ddl, $noRowset];
        yield 'alter logfile group' => ['ALTER LOGFILE GROUP g ADD UNDOFILE \'f\' ENGINE = NDB', StatementKind::AlterLogfileGroup, $ddl, $noRowset];
        yield 'drop logfile group' => ['DROP LOGFILE GROUP g ENGINE = NDB', StatementKind::DropLogfileGroup, $ddl, $noRowset];
        yield 'create server' => ['CREATE SERVER s FOREIGN DATA WRAPPER mysql OPTIONS (HOST \'h\')', StatementKind::CreateServer, $ddl, $noRowset];
        yield 'alter server' => ['ALTER SERVER s OPTIONS (USER \'x\')', StatementKind::AlterServer, $ddl, $noRowset];
        yield 'drop server' => ['DROP SERVER IF EXISTS s', StatementKind::DropServer, $ddl, $noRowset];
        yield 'create spatial reference system' => ['CREATE SPATIAL REFERENCE SYSTEM 4120 NAME \'x\' DEFINITION \'y\'', StatementKind::CreateSpatialReferenceSystem, $ddl, $noRowset];
        yield 'create or replace spatial reference system' => ['CREATE OR REPLACE SPATIAL REFERENCE SYSTEM 4120 NAME \'x\' DEFINITION \'y\'', StatementKind::CreateSpatialReferenceSystem, $ddl, $noRowset];
        yield 'drop spatial reference system' => ['DROP SPATIAL REFERENCE SYSTEM 4120', StatementKind::DropSpatialReferenceSystem, $ddl, $noRowset];
        yield 'create resource group' => ['CREATE RESOURCE GROUP g TYPE = USER', StatementKind::CreateResourceGroup, $notDdl, $noRowset];
        yield 'alter resource group' => ['ALTER RESOURCE GROUP g VCPU = 0', StatementKind::AlterResourceGroup, $notDdl, $noRowset];
        yield 'drop resource group' => ['DROP RESOURCE GROUP g', StatementKind::DropResourceGroup, $notDdl, $noRowset];
        yield 'set names' => ['SET NAMES utf8mb4', StatementKind::SetNames, $notDdl, $noRowset];
        yield 'set names and a variable' => ['SET NAMES utf8mb4, @a = 1', StatementKind::SetVariable, $notDdl, $noRowset];
        yield 'set a variable and names' => ['SET @a = 1, NAMES utf8mb4', StatementKind::SetVariable, $notDdl, $noRowset];
        yield 'set names and character set' => ['SET NAMES utf8mb4, CHARACTER SET utf8mb4', StatementKind::SetNames, $notDdl, $noRowset];
        yield 'set character set and names' => ['SET CHARACTER SET utf8mb4, NAMES utf8mb4', StatementKind::SetCharacterSet, $notDdl, $noRowset];
        yield 'set charset' => ['SET CHARSET DEFAULT', StatementKind::SetCharacterSet, $notDdl, $noRowset];
        yield 'set session transaction' => ['SET SESSION TRANSACTION READ WRITE', StatementKind::SetTransaction, $notDdl, $noRowset];
        yield 'set password' => ['SET PASSWORD = \'x\'', StatementKind::SetPassword, $notDdl, $noRowset];
        yield 'set role' => ['SET ROLE ALL', StatementKind::SetRole, $notDdl, $noRowset];
        yield 'set default role' => ['SET DEFAULT ROLE NONE TO u', StatementKind::SetDefaultRole, $notDdl, $noRowset];
        yield 'set resource group' => ['SET RESOURCE GROUP rg', StatementKind::SetResourceGroup, $notDdl, $noRowset];
        yield 'deallocate prepare' => ['DEALLOCATE PREPARE s', StatementKind::Deallocate, $notDdl, $noRowset];
        yield 'drop prepare' => ['DROP PREPARE s', StatementKind::Deallocate, $notDdl, $noRowset];
        yield 'alter user' => ['ALTER USER u ACCOUNT LOCK', StatementKind::AlterUser, $notDdl, $noRowset];
        yield 'alter user default role' => ['ALTER USER u DEFAULT ROLE ALL', StatementKind::AlterUser, $notDdl, $noRowset];
        yield 'alter user registration' => ['ALTER USER u 2 FACTOR UNREGISTER', StatementKind::AlterUser, $notDdl, $noRowset];
        yield 'drop user' => ['DROP USER u', StatementKind::DropUser, $notDdl, $noRowset];
        yield 'rename user' => ['RENAME USER a TO b', StatementKind::RenameUser, $notDdl, $noRowset];
        yield 'create role' => ['CREATE ROLE r', StatementKind::CreateRole, $notDdl, $noRowset];
        yield 'drop role' => ['DROP ROLE r', StatementKind::DropRole, $notDdl, $noRowset];
        yield 'grant role' => ['GRANT r TO u', StatementKind::Grant, $notDdl, $noRowset];
        yield 'grant proxy' => ['GRANT PROXY ON a TO b', StatementKind::Grant, $notDdl, $noRowset];
        yield 'revoke' => ['REVOKE SELECT ON *.* FROM u', StatementKind::Revoke, $notDdl, $noRowset];
        yield 'revoke all' => ['REVOKE ALL, GRANT OPTION FROM u', StatementKind::Revoke, $notDdl, $noRowset];
        yield 'revoke role' => ['REVOKE r FROM u', StatementKind::Revoke, $notDdl, $noRowset];
        yield 'revoke proxy' => ['REVOKE PROXY ON a FROM b', StatementKind::Revoke, $notDdl, $noRowset];
        yield 'resignal' => ['RESIGNAL', StatementKind::Resignal, $notDdl, $noRowset];
        yield 'get diagnostics' => ['GET DIAGNOSTICS @n = NUMBER', StatementKind::GetDiagnostics, $notDdl, $noRowset];
        yield 'create loadable function' => ['CREATE FUNCTION f RETURNS INTEGER SONAME \'f.so\'', StatementKind::CreateFunction, $ddl, $noRowset];
        yield 'alter event' => ['ALTER EVENT e ENABLE', StatementKind::AlterEvent, $ddl, $noRowset];
    }

    public function testStatementWithoutGrammarCheckIsMarked(): void
    {
        $parser = TestParser::create();

        $checked = $parser->parseSingleStatement('SET @a = 1');
        self::assertInstanceOf(GenericStatement::class, $checked);
        self::assertTrue($checked->isChecked);

        $unchecked = $parser->parseSingleStatement('FLUSH anything that follows');
        self::assertInstanceOf(GenericStatement::class, $unchecked);
        self::assertFalse($unchecked->isChecked);
    }

    public function testStoredProgramBodyIsOneStatement(): void
    {
        $sql = <<<'SQL'
            CREATE FUNCTION f(a INT) RETURNS INT
            BEGIN
                DECLARE b INT DEFAULT 0;
                loop_label: LOOP
                    SET b = b + 1;
                    IF b > a THEN LEAVE loop_label; END IF;
                END LOOP loop_label;
                RETURN b;
            END;
            SELECT f(1)
            SQL;

        $statements = TestParser::create()->parse($sql);

        self::assertCount(2, $statements);
        self::assertSame(StatementKind::CreateFunction, $statements[0]->kind);
        self::assertStringEndsWith('END', $statements[0]->getSql());
        self::assertSame('SELECT f(1)', $statements[1]->getSql());
    }

    public function testBeginStartsBlockOnlyInStoredProgram(): void
    {
        $parser = TestParser::create();

        self::assertCount(3, $parser->parse('BEGIN; SELECT 1; COMMIT'));
        self::assertCount(1, $parser->parse('CREATE PROCEDURE p() BEGIN SELECT 1; END'));
    }

    /**
     * @param list<StatementKind> $kinds
     */
    #[DataProvider('provideStoredProgramBodies')]
    public function testStatementKindsInStoredProgram(
        string $body,
        array $kinds,
    ): void
    {
        $procedure = TestParser::create()->parseSingleStatement("CREATE PROCEDURE p() {$body}");
        $statements = $procedure->find(Statement::class);

        self::assertSame(
            [StatementKind::CreateProcedure, ...$kinds],
            array_map(static fn (Statement $statement): StatementKind => $statement->kind, $statements),
        );
        foreach ($statements as $statement) {
            self::assertSame($statement === $procedure, $statement->isDdl());
            self::assertFalse($statement->returnsRowset());
        }
    }

    /**
     * @return iterable<string, array{string, list<StatementKind>}>
     */
    public static function provideStoredProgramBodies(): iterable
    {
        yield 'transaction' => [
            'BEGIN START TRANSACTION; BEGIN END; ROLLBACK TO sp; ROLLBACK; END',
            [StatementKind::Block, StatementKind::StartTransaction, StatementKind::Block, StatementKind::RollbackToSavepoint, StatementKind::Rollback],
        ];
        yield 'if' => ['IF 1 THEN DO 1; ELSE SET @a = 1; END IF', [StatementKind::If, StatementKind::Do, StatementKind::SetVariable]];
        yield 'case' => ['CASE WHEN 1 THEN DO 1; END CASE', [StatementKind::Case, StatementKind::Do]];
        yield 'loop' => ['l: LOOP ITERATE l; LEAVE l; END LOOP', [StatementKind::Loop, StatementKind::Iterate, StatementKind::Leave]];
        yield 'repeat' => ['REPEAT DO 1; UNTIL 1 END REPEAT', [StatementKind::Repeat, StatementKind::Do]];
        yield 'while' => ['WHILE 1 DO DO 1; END WHILE', [StatementKind::While, StatementKind::Do]];
        yield 'cursor' => [
            'BEGIN DECLARE a INT; DECLARE c CURSOR FOR SELECT 1; OPEN c; FETCH c INTO a; CLOSE c; END',
            [StatementKind::Block, StatementKind::OpenCursor, StatementKind::FetchCursor, StatementKind::CloseCursor],
        ];
        yield 'handler' => ['BEGIN DECLARE EXIT HANDLER FOR SQLEXCEPTION RESIGNAL; END', [StatementKind::Block, StatementKind::Resignal]];
    }

    public function testReturnStatementKind(): void
    {
        $function = TestParser::create()->parseSingleStatement('CREATE FUNCTION f() RETURNS INT RETURN 1');

        self::assertSame(StatementKind::Return, $function->find(Statement::class)[1]->kind);
    }

    public function testAlterTableActions(): void
    {
        $statement = TestParser::create()->parseSingleStatement(<<<'SQL'
            ALTER TABLE db.orders
                ADD COLUMN note VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'it''s a note' AFTER id,
                ADD total DECIMAL(10, 2) UNSIGNED NULL FIRST,
                ADD COLUMN (x INT, y INT, INDEX (x)),
                ADD INDEX idx_note (note(10) DESC, id),
                ADD UNIQUE KEY uniq_total (total),
                ADD PRIMARY KEY (id),
                ADD CONSTRAINT PRIMARY KEY (id),
                ADD CONSTRAINT fk_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE SET NULL,
                ADD FOREIGN KEY (account_id) REFERENCES crm.accounts (id),
                ADD CONSTRAINT positive CHECK (total > 0) NOT ENFORCED,
                ADD CHECK (x < y),
                CHANGE COLUMN old_name new_name INT,
                MODIFY flag TINYINT(1) NOT NULL,
                DROP COLUMN legacy,
                DROP INDEX idx_legacy,
                DROP PRIMARY KEY,
                DROP FOREIGN KEY fk_legacy,
                DROP CHECK chk_legacy,
                DROP CONSTRAINT con_legacy,
                ALTER COLUMN a SET DEFAULT 5,
                ALTER b DROP DEFAULT,
                ALTER c SET INVISIBLE,
                ALTER INDEX idx_a INVISIBLE,
                ALTER CONSTRAINT con_a NOT ENFORCED,
                RENAME COLUMN a TO b,
                RENAME INDEX idx_a TO idx_b,
                RENAME TO db.purchases,
                CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
                FORCE,
                ENGINE = InnoDB,
                COMMENT = 'the ''orders'' table',
                ALGORITHM = inplace,
                LOCK = NONE
            SQL);

        self::assertInstanceOf(AlterTableStatement::class, $statement);
        self::assertSame('db', $statement->table->schema);
        self::assertSame('orders', $statement->table->name);
        self::assertSame('db.orders', $statement->table->getFullName());
        self::assertSame(AlterAlgorithm::Inplace, $statement->algorithm);
        self::assertSame(AlterLock::None, $statement->lock);
        self::assertNull($statement->validation);
        self::assertTrue($statement->isInplaceWithoutLock());
        self::assertFalse($statement->isInstant());

        self::assertSame(
            [
                AddColumn::class,
                AddColumn::class,
                AddColumn::class,
                AddColumn::class,
                AddIndex::class,
                AddIndex::class,
                AddIndex::class,
                AddIndex::class,
                AddIndex::class,
                AddForeignKey::class,
                AddForeignKey::class,
                AddCheck::class,
                AddCheck::class,
                ChangeColumn::class,
                ModifyColumn::class,
                DropColumn::class,
                DropIndex::class,
                DropPrimaryKey::class,
                DropForeignKey::class,
                DropCheck::class,
                DropConstraint::class,
                SetColumnDefault::class,
                DropColumnDefault::class,
                SetColumnVisibility::class,
                AlterIndex::class,
                AlterConstraint::class,
                RenameColumn::class,
                RenameIndex::class,
                RenameTable::class,
                ConvertToCharset::class,
                KeywordAction::class,
                SetTableOption::class,
                SetTableOption::class,
            ],
            array_map(static fn (object $action): string => $action::class, $statement->actions),
        );

        [
            $addNote,
            $addTotal,
            $addX,
            $addY,
            $addXIndex,
            $addIndex,
            $addUnique,
            $addPrimaryKey,
            $addNamedPrimaryKey,
            $addNamedForeignKey,
            $addForeignKey,
            $addNamedCheck,
            $addCheck,
            $change,
            $modify,
            $dropColumn,
            $dropIndex,
            ,
            $dropForeignKey,
            $dropCheck,
            $dropConstraint,
            $setDefault,
            $dropDefault,
            $setInvisible,
            $alterIndex,
            $alterConstraint,
            $renameColumn,
            $renameIndex,
            $renameTable,
            $convert,
            $force,
        ] = $statement->actions;

        self::assertInstanceOf(AddColumn::class, $addNote);
        self::assertSame('note', $addNote->column->name);
        self::assertSame('VARCHAR', $addNote->column->type->name);
        self::assertSame(['255'], $addNote->column->type->parameters);
        self::assertFalse($addNote->column->nullable);
        self::assertInstanceOf(Literal::class, $addNote->column->default);
        self::assertSame('', $addNote->column->default->value);
        self::assertSame("it's a note", $addNote->column->comment);
        self::assertNotNull($addNote->position);
        self::assertSame('id', $addNote->position->after);
        self::assertSame("ADD COLUMN note VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'it''s a note' AFTER id", $addNote->getSql());

        self::assertInstanceOf(AddColumn::class, $addTotal);
        self::assertSame('DECIMAL', $addTotal->column->type->name);
        self::assertSame(['10', '2'], $addTotal->column->type->parameters);
        self::assertTrue($addTotal->column->type->isUnsigned());
        self::assertTrue($addTotal->column->nullable);
        self::assertNull($addTotal->column->default);
        self::assertNotNull($addTotal->position);
        self::assertTrue($addTotal->position->isFirst());

        self::assertInstanceOf(AddColumn::class, $addX);
        self::assertInstanceOf(AddColumn::class, $addY);
        self::assertInstanceOf(AddIndex::class, $addXIndex);
        self::assertSame(['x INT', 'y INT', 'INDEX (x)'], [$addX->getSql(), $addY->getSql(), $addXIndex->getSql()]);
        self::assertSame(['x', 'y'], [$addX->column->name, $addY->column->name]);
        self::assertNull($addX->position);

        self::assertInstanceOf(AddIndex::class, $addIndex);
        self::assertSame(IndexKind::Index, $addIndex->index->kind);
        self::assertNull($addIndex->index->constraintName);
        self::assertSame('idx_note', $addIndex->index->name);
        self::assertCount(2, $addIndex->index->parts);
        self::assertSame('note', $addIndex->index->parts[0]->column);
        self::assertSame('10', $addIndex->index->parts[0]->length);
        self::assertSame(SortDirection::Desc, $addIndex->index->parts[0]->direction);

        self::assertInstanceOf(AddIndex::class, $addUnique);
        self::assertSame(IndexKind::Unique, $addUnique->index->kind);

        self::assertInstanceOf(AddIndex::class, $addPrimaryKey);
        self::assertSame(IndexKind::PrimaryKey, $addPrimaryKey->index->kind);
        self::assertNull($addPrimaryKey->index->constraintName);

        self::assertInstanceOf(AddIndex::class, $addNamedPrimaryKey);
        self::assertNull($addNamedPrimaryKey->index->constraintName);

        self::assertInstanceOf(AddForeignKey::class, $addNamedForeignKey);
        self::assertSame('fk_user', $addNamedForeignKey->foreignKey->constraintName);
        self::assertSame(['user_id'], $addNamedForeignKey->foreignKey->columns);
        self::assertSame('users', $addNamedForeignKey->foreignKey->reference->table->name);
        self::assertSame(['id'], $addNamedForeignKey->foreignKey->reference->columns);
        self::assertSame(ReferenceAction::Cascade, $addNamedForeignKey->foreignKey->reference->onDelete);
        self::assertSame(ReferenceAction::SetNull, $addNamedForeignKey->foreignKey->reference->onUpdate);

        self::assertInstanceOf(AddForeignKey::class, $addForeignKey);
        self::assertNull($addForeignKey->foreignKey->constraintName);
        self::assertSame('crm', $addForeignKey->foreignKey->reference->table->schema);

        self::assertInstanceOf(AddCheck::class, $addNamedCheck);
        self::assertSame('positive', $addNamedCheck->check->constraintName);
        self::assertFalse($addNamedCheck->check->enforced);
        self::assertSame('total > 0', $addNamedCheck->check->expression->getSql());

        self::assertInstanceOf(AddCheck::class, $addCheck);
        self::assertNull($addCheck->check->constraintName);
        self::assertNull($addCheck->check->enforced);

        self::assertInstanceOf(ChangeColumn::class, $change);
        self::assertSame('old_name', $change->oldName);
        self::assertSame('new_name', $change->column->name);

        self::assertInstanceOf(ModifyColumn::class, $modify);
        self::assertSame('flag', $modify->column->name);

        self::assertInstanceOf(DropColumn::class, $dropColumn);
        self::assertSame('legacy', $dropColumn->name);
        self::assertInstanceOf(DropIndex::class, $dropIndex);
        self::assertSame('idx_legacy', $dropIndex->name);
        self::assertInstanceOf(DropForeignKey::class, $dropForeignKey);
        self::assertSame('fk_legacy', $dropForeignKey->name);
        self::assertInstanceOf(DropCheck::class, $dropCheck);
        self::assertSame('chk_legacy', $dropCheck->name);
        self::assertInstanceOf(DropConstraint::class, $dropConstraint);
        self::assertSame('con_legacy', $dropConstraint->name);

        self::assertInstanceOf(SetColumnDefault::class, $setDefault);
        self::assertSame('5', $setDefault->value->getSql());

        self::assertInstanceOf(DropColumnDefault::class, $dropDefault);
        self::assertNotSame('', $dropDefault->name);

        self::assertInstanceOf(SetColumnVisibility::class, $setInvisible);
        self::assertFalse($setInvisible->visible);

        self::assertInstanceOf(AlterIndex::class, $alterIndex);
        self::assertFalse($alterIndex->visible);
        self::assertInstanceOf(AlterConstraint::class, $alterConstraint);
        self::assertFalse($alterConstraint->enforced);

        self::assertInstanceOf(RenameColumn::class, $renameColumn);
        self::assertSame(['a', 'b'], [$renameColumn->oldName, $renameColumn->newName]);
        self::assertInstanceOf(RenameIndex::class, $renameIndex);
        self::assertSame(['idx_a', 'idx_b'], [$renameIndex->oldName, $renameIndex->newName]);
        self::assertInstanceOf(RenameTable::class, $renameTable);
        self::assertSame('db.purchases', $renameTable->newName->getFullName());

        self::assertInstanceOf(ConvertToCharset::class, $convert);
        self::assertSame('utf8mb4', $convert->charset);
        self::assertSame('utf8mb4_bin', $convert->collation);

        self::assertInstanceOf(KeywordAction::class, $force);
        self::assertSame(KeywordActionKind::Force, $force->kind);

        self::assertSame(
            [['ENGINE', 'InnoDB'], ['COMMENT', "the 'orders' table"]],
            array_map(static fn (TableOption $option): array => [$option->name, $option->value], $statement->getOptions()),
        );
    }

    public function testAlterTableAlgorithm(): void
    {
        $parser = TestParser::create();

        $instant = $parser->parseSingleStatement('ALTER TABLE t ADD COLUMN a INT, ALGORITHM=INSTANT');
        self::assertInstanceOf(AlterTableStatement::class, $instant);
        self::assertTrue($instant->isInstant());
        self::assertFalse($instant->isInplaceWithoutLock());

        $inplaceOnly = $parser->parseSingleStatement('ALTER TABLE t ADD INDEX (a), ALGORITHM=INPLACE');
        self::assertInstanceOf(AlterTableStatement::class, $inplaceOnly);
        self::assertFalse($inplaceOnly->isInplaceWithoutLock());

        $modifiersFirst = $parser->parseSingleStatement('ALTER TABLE t LOCK NONE, ALGORITHM INPLACE, WITHOUT VALIDATION, ADD INDEX (a)');
        self::assertInstanceOf(AlterTableStatement::class, $modifiersFirst);
        self::assertTrue($modifiersFirst->isInplaceWithoutLock());
        self::assertFalse($modifiersFirst->validation);

        $repartition = $parser->parseSingleStatement('ALTER TABLE t ADD COLUMN a INT PARTITION BY HASH (a) PARTITIONS 4');
        self::assertInstanceOf(AlterTableStatement::class, $repartition);
        self::assertNotNull($repartition->partitioning);
        self::assertSame('PARTITION BY HASH (a) PARTITIONS 4', $repartition->partitioning->getSql());
    }

    public function testCreateTable(): void
    {
        $statement = TestParser::create()->parseSingleStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `order item` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `uuid` binary(16) NOT NULL COMMENT '(DC2Type:uuid)',
                `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
                `state` enum('new','it''s done') NOT NULL DEFAULT 'new',
                `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
                `total` int GENERATED ALWAYS AS ((`id` * 2)) STORED,
                `ratio` double DEFAULT (rand()),
                `hidden` int DEFAULT NULL /*!80023 INVISIBLE */,
                PRIMARY KEY (`id`),
                UNIQUE KEY `UNIQ_uuid` (`uuid`),
                KEY `IDX_name` (`name`(20)) USING BTREE,
                KEY `IDX_expr` ((lower(`name`))),
                CONSTRAINT `FK_order` FOREIGN KEY (`id`) REFERENCES `order` (`id`) ON DELETE CASCADE,
                CONSTRAINT `CHK_total` CHECK ((`total` >= 0)) /*!80016 NOT ENFORCED */
            ) ENGINE=InnoDB AUTO_INCREMENT=42 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci ROW_FORMAT=DYNAMIC COMMENT='it''s "quoted"'
            /*!50100 PARTITION BY HASH (`id`) PARTITIONS 4 */
            SQL);

        self::assertInstanceOf(CreateTableStatement::class, $statement);
        self::assertSame('order item', $statement->table->name);
        self::assertTrue($statement->ifNotExists);
        self::assertFalse($statement->temporary);
        self::assertCount(14, $statement->elements);

        $columns = $statement->getColumns();
        self::assertSame(
            ['id', 'uuid', 'name', 'state', 'created_at', 'total', 'ratio', 'hidden'],
            array_map(static fn (ColumnDefinition $column): string => $column->name, $columns),
        );

        [$id, $uuid, $name, $state, $createdAt, $total, $ratio, $hidden] = $columns;

        self::assertSame('BIGINT', $id->type->name);
        self::assertSame([DataTypeAttribute::Unsigned], $id->type->attributes);
        self::assertTrue($id->autoIncrement);
        self::assertFalse($id->nullable);
        self::assertFalse($id->hasDefault());
        self::assertTrue($name->hasDefault());

        self::assertSame('BINARY', $uuid->type->name);
        self::assertSame(['16'], $uuid->type->parameters);
        self::assertSame('(DC2Type:uuid)', $uuid->comment);

        self::assertSame('utf8mb4', $name->type->charset);
        self::assertSame('utf8mb4_bin', $name->collation);
        self::assertNull($name->nullable);
        self::assertInstanceOf(Literal::class, $name->default);
        self::assertSame(LiteralType::Null, $name->default->type);

        self::assertSame('ENUM', $state->type->name);
        self::assertSame(['new', "it's done"], $state->type->getValueTexts());

        self::assertInstanceOf(FunctionCall::class, $createdAt->default);
        self::assertSame('CURRENT_TIMESTAMP', $createdAt->default->name);
        self::assertSame('CURRENT_TIMESTAMP(6)', $createdAt->default->getSql());
        self::assertNotNull($createdAt->onUpdate);

        self::assertSame(GeneratedColumnStorage::Stored, $total->generated?->storage);
        self::assertSame('(`id` * 2)', $total->generated->expression->getSql());

        self::assertInstanceOf(Parenthesized::class, $ratio->default);
        self::assertSame('(rand())', $ratio->default->getSql());

        self::assertFalse($hidden->visible);

        $indexes = [];
        foreach ($statement->elements as $element) {
            if ($element instanceof IndexDefinition) {
                $indexes[] = [$element->kind, $element->name, $element->type];
            }
        }
        self::assertSame(
            [
                [IndexKind::PrimaryKey, null, null],
                [IndexKind::Unique, 'UNIQ_uuid', null],
                [IndexKind::Index, 'IDX_name', IndexType::Btree],
                [IndexKind::Index, 'IDX_expr', null],
            ],
            $indexes,
        );

        $expressionIndex = $statement->elements[11];
        self::assertInstanceOf(IndexDefinition::class, $expressionIndex);
        self::assertNull($expressionIndex->parts[0]->column);
        self::assertNotNull($expressionIndex->parts[0]->expression);
        self::assertSame('lower(`name`)', $expressionIndex->parts[0]->expression->getSql());

        $foreignKeys = $statement->getForeignKeys();
        self::assertCount(1, $foreignKeys);
        self::assertSame('FK_order', $foreignKeys[0]->constraintName);
        self::assertSame('order', $foreignKeys[0]->reference->table->name);

        $check = $statement->elements[13];
        self::assertInstanceOf(CheckDefinition::class, $check);
        self::assertSame('CHK_total', $check->constraintName);
        self::assertFalse($check->enforced);

        self::assertSame(
            [
                ['ENGINE', 'InnoDB', TableOptionValueKind::Name],
                ['AUTO_INCREMENT', '42', TableOptionValueKind::Number],
                ['CHARACTER SET', 'utf8mb4', TableOptionValueKind::Name],
                ['COLLATE', 'utf8mb4_0900_ai_ci', TableOptionValueKind::Name],
                ['ROW_FORMAT', 'DYNAMIC', TableOptionValueKind::Keyword],
                ['COMMENT', 'it\'s "quoted"', TableOptionValueKind::String],
            ],
            array_map(static fn (TableOption $option): array => [$option->name, $option->value, $option->valueKind], $statement->options),
        );
        self::assertSame('it\'s "quoted"', $statement->getOption(TableOption::COMMENT)?->value);
        self::assertNull($statement->getOption('TABLESPACE'));

        self::assertNotNull($statement->partitioning);
        self::assertSame('PARTITION BY HASH (`id`) PARTITIONS 4', $statement->partitioning->getSql());
    }

    public function testCreateTableGivesLastOfRepeatedOptions(): void
    {
        $statement = TestParser::create()->parseSingleStatement(
            "CREATE TABLE t (a INT) ENGINE=MyISAM, ENGINE=InnoDB COMMENT 'first' COMMENT 'second' AUTO_INCREMENT 5 AUTO_INCREMENT 7"
            . ' ROW_FORMAT=COMPACT ROW_FORMAT=DYNAMIC COLLATE utf8mb4_bin DEFAULT COLLATE utf8mb4_0900_ai_ci',
        );
        self::assertInstanceOf(CreateTableStatement::class, $statement);

        self::assertCount(10, $statement->options);
        self::assertSame('InnoDB', $statement->getOption(TableOption::ENGINE)?->value);
        self::assertSame('second', $statement->getOption(TableOption::COMMENT)?->value);
        self::assertSame('7', $statement->getOption(TableOption::AUTO_INCREMENT)?->value);
        self::assertSame('DYNAMIC', $statement->getOption(TableOption::ROW_FORMAT)?->value);
        self::assertSame('utf8mb4_0900_ai_ci', $statement->getOption(TableOption::COLLATE)?->value);
    }

    public function testCreateTableForms(): void
    {
        $parser = TestParser::create();

        $like = $parser->parseSingleStatement('CREATE TEMPORARY TABLE t LIKE db.u');
        self::assertInstanceOf(CreateTableLikeStatement::class, $like);
        self::assertTrue($like->temporary);
        self::assertSame('db.u', $like->likeTable->getFullName());

        $select = $parser->parseSingleStatement('CREATE TABLE t (a INT) ENGINE=InnoDB IGNORE AS SELECT 1 AS a');
        self::assertInstanceOf(CreateTableStatement::class, $select);
        self::assertSame(DuplicateHandling::Ignore, $select->asQuery?->duplicateHandling);
        self::assertSame('SELECT 1 AS a', $select->asQuery->query->getSql());

        $columnForeignKey = $parser->parseSingleStatement('CREATE TABLE t (a INT REFERENCES u (id), FOREIGN KEY (a) REFERENCES u (id))');
        self::assertInstanceOf(CreateTableStatement::class, $columnForeignKey);
        self::assertSame('u', $columnForeignKey->getColumns()[0]->reference?->table->name);
        self::assertCount(1, $columnForeignKey->getForeignKeys());
        self::assertInstanceOf(ForeignKeyDefinition::class, $columnForeignKey->elements[1]);
    }

    public function testLastEnforcementClauseOfColumnCheckWins(): void
    {
        $statement = TestParser::create()->parseSingleStatement('CREATE TABLE t (d INT CHECK (d > 0) ENFORCED NOT ENFORCED, e INT CHECK (e > 0) NOT ENFORCED ENFORCED)');
        self::assertInstanceOf(CreateTableStatement::class, $statement);

        self::assertSame(
            [false, true],
            array_map(static fn (ColumnDefinition $column): ?bool => $column->checks[0]->enforced, $statement->getColumns()),
        );
    }

    public function testColumnKeepsPrimaryKeyAndUniqueKey(): void
    {
        $statement = TestParser::create()->parseSingleStatement('CREATE TABLE k1 (a INT UNIQUE PRIMARY KEY, b INT UNIQUE KEY KEY, c INT KEY, d INT UNIQUE, e INT)');
        self::assertInstanceOf(CreateTableStatement::class, $statement);

        self::assertSame(
            [[true, true], [true, true], [true, false], [false, true], [false, false]],
            array_map(static fn (ColumnDefinition $column): array => [$column->primaryKey, $column->uniqueKey], $statement->getColumns()),
        );
    }

    public function testAlgorithmAndLockCanBeQuotedAndMustBeKnown(): void
    {
        $parser = TestParser::create();

        $statement = $parser->parseSingleStatement('ALTER TABLE t ALGORITHM = `inplace`, LOCK DEFAULT, FORCE');
        self::assertInstanceOf(AlterTableStatement::class, $statement);
        self::assertSame(AlterAlgorithm::Inplace, $statement->algorithm);
        self::assertSame(AlterLock::Default, $statement->lock);

        self::assertSyntaxError(
            static fn (): array => $parser->parse('ALTER TABLE t ALGORITHM = fast, FORCE'),
            "near 'fast, FORCE' at line 1, column 27: expected DEFAULT or INSTANT or INPLACE or COPY.",
        );
        self::assertSyntaxError(
            static fn (): array => $parser->parse('DROP INDEX i ON t LOCK = 1'),
            "near '1' at line 1, column 26: expected DEFAULT or NONE or SHARED or EXCLUSIVE.",
        );
    }

    public function testOperatorSynonymsAreOneCase(): void
    {
        foreach (['a != b' => [BinaryOperator::NotEqual, '!='], 'a || b' => [BinaryOperator::Or, '||'], 'a mod b' => [BinaryOperator::Modulo, 'MOD']] as $sql => [$operator, $symbol]) {
            $statement = TestParser::create()->parseSingleStatement("SELECT {$sql}");
            self::assertInstanceOf(SelectStatement::class, $statement);
            self::assertInstanceOf(SelectSpecification::class, $statement->query->body);
            $expression = $statement->query->body->items[0]->expression;

            self::assertInstanceOf(BinaryOperation::class, $expression);
            self::assertSame($operator, $expression->operator);
            self::assertSame($symbol, $expression->symbol);
        }
    }

    public function testIndexAndTableStatements(): void
    {
        $parser = TestParser::create();

        $createIndex = $parser->parseSingleStatement('CREATE UNIQUE INDEX idx USING HASH ON db.t (a, b(5) DESC) COMMENT \'c\' LOCK=none ALGORITHM=inplace');
        self::assertInstanceOf(CreateIndexStatement::class, $createIndex);
        self::assertSame(IndexKind::Unique, $createIndex->indexKind);
        self::assertSame('idx', $createIndex->indexName);
        self::assertSame(IndexType::Hash, $createIndex->type);
        self::assertSame('c', $createIndex->comment);
        self::assertSame(['a', 'b'], array_map(static fn (IndexPart $part): ?string => $part->column, $createIndex->parts));
        self::assertSame([$createIndex->table, ...$createIndex->parts], $createIndex->getChildren());
        self::assertSame('db.t', $createIndex->table->getFullName());
        self::assertTrue($createIndex->isInplaceWithoutLock());

        $dropIndex = $parser->parseSingleStatement('DROP INDEX idx ON t ALGORITHM=INPLACE');
        self::assertInstanceOf(DropIndexStatement::class, $dropIndex);
        self::assertSame('idx', $dropIndex->indexName);
        self::assertSame(AlterAlgorithm::Inplace, $dropIndex->algorithm);
        self::assertNull($dropIndex->lock);
        self::assertFalse($dropIndex->isInplaceWithoutLock());

        $dropTable = $parser->parseSingleStatement('DROP TEMPORARY TABLE IF EXISTS a, db.b CASCADE');
        self::assertInstanceOf(DropTableStatement::class, $dropTable);
        self::assertTrue($dropTable->temporary);
        self::assertTrue($dropTable->ifExists);
        self::assertSame(DropBehavior::Cascade, $dropTable->behavior);
        self::assertSame(['a', 'db.b'], array_map(static fn (TableName $table): string => $table->getFullName(), $dropTable->tables));

        $rename = $parser->parseSingleStatement('RENAME TABLE a TO b, c TO d');
        self::assertInstanceOf(RenameTableStatement::class, $rename);
        self::assertCount(2, $rename->renames);
        self::assertSame('c', $rename->renames[1]->oldName->name);
        self::assertSame('d', $rename->renames[1]->newName->name);

        $truncate = $parser->parseSingleStatement('TRUNCATE TABLE db.t');
        self::assertInstanceOf(TruncateTableStatement::class, $truncate);
        self::assertSame('db.t', $truncate->table->getFullName());
    }

    public function testSelect(): void
    {
        $statement = TestParser::create()->parseSingleStatement(<<<'SQL'
            SELECT DISTINCT o.id AS id, COUNT(*) total, o.*
            FROM orders o
            JOIN users u ON u.id = o.user_id
            WHERE o.state = :state AND (o.total > ? OR o.flag)
            GROUP BY o.id
            HAVING total > 1
            ORDER BY o.id DESC, total
            LIMIT 10 OFFSET 20
            FOR UPDATE SKIP LOCKED
            SQL);

        self::assertInstanceOf(SelectStatement::class, $statement);
        $query = $statement->query;
        self::assertNull($query->with);
        self::assertNull($query->getInto());
        self::assertCount(1, $query->locking);
        self::assertSame('FOR UPDATE SKIP LOCKED', $query->locking[0]->getSql());
        self::assertCount(2, $query->orderBy);
        self::assertSame(SortDirection::Desc, $query->orderBy[0]->direction);
        self::assertNull($query->orderBy[1]->direction);
        self::assertNotNull($query->limit);
        self::assertSame('10', $query->limit->count->getSql());
        self::assertSame('20', $query->limit->offset?->getSql());

        $body = $query->body;
        self::assertInstanceOf(SelectSpecification::class, $body);
        self::assertSame([SelectOption::Distinct], $body->options);
        self::assertCount(3, $body->items);

        self::assertSame('id', $body->items[0]->alias);
        self::assertInstanceOf(Identifier::class, $body->items[0]->expression);
        self::assertSame(['o', 'id'], $body->items[0]->expression->parts);
        self::assertTrue($body->items[0]->expression->isQualified());
        self::assertSame('id', $body->items[0]->expression->getName());

        self::assertSame('total', $body->items[1]->alias);
        self::assertInstanceOf(AggregateFunctionCall::class, $body->items[1]->expression);
        self::assertSame('COUNT', $body->items[1]->expression->name);
        self::assertInstanceOf(Asterisk::class, $body->items[1]->expression->arguments[0]);

        self::assertInstanceOf(Asterisk::class, $body->items[2]->expression);
        self::assertSame(['o'], $body->items[2]->expression->qualifier);

        self::assertCount(1, $body->from);
        self::assertInstanceOf(JoinedTable::class, $body->from[0]);
        self::assertSame(JoinType::Join, $body->from[0]->type);
        self::assertInstanceOf(NamedTable::class, $body->from[0]->left);
        self::assertSame('orders', $body->from[0]->left->table->name);
        self::assertSame('o', $body->from[0]->left->alias);
        self::assertSame('u.id = o.user_id', $body->from[0]->on?->getSql());

        self::assertInstanceOf(BinaryOperation::class, $body->where);
        self::assertSame(BinaryOperator::And, $body->where->operator);
        self::assertInstanceOf(BinaryOperation::class, $body->where->left);
        self::assertInstanceOf(Placeholder::class, $body->where->left->right);
        self::assertSame('state', $body->where->left->right->name);
        self::assertInstanceOf(Parenthesized::class, $body->where->right);
        self::assertInstanceOf(BinaryOperation::class, $body->where->right->expression);
        self::assertSame(BinaryOperator::Or, $body->where->right->expression->operator);

        self::assertCount(1, $body->groupBy);
        self::assertSame('total > 1', $body->having?->getSql());
    }

    public function testSelectForms(): void
    {
        $parser = TestParser::create();

        $union = $parser->parseSingleStatement('SELECT 1 UNION ALL SELECT 2 INTERSECT SELECT 3 ORDER BY 1');
        self::assertInstanceOf(SelectStatement::class, $union);
        self::assertInstanceOf(SetOperation::class, $union->query->body);
        self::assertSame(SetOperator::Union, $union->query->body->operator);
        self::assertSame(SetQuantifier::All, $union->query->body->quantifier);
        self::assertInstanceOf(SetOperation::class, $union->query->body->right);
        self::assertSame(SetOperator::Intersect, $union->query->body->right->operator);
        self::assertCount(1, $union->query->orderBy);

        $with = $parser->parseSingleStatement('WITH RECURSIVE c (n) AS (SELECT 1) SELECT n FROM c');
        self::assertInstanceOf(SelectStatement::class, $with);
        self::assertNotNull($with->query->with);
        self::assertTrue($with->query->with->recursive);
        self::assertSame('c', $with->query->with->expressions[0]->name);
        self::assertSame(['n'], $with->query->with->expressions[0]->columns);

        $derived = $parser->parseSingleStatement('SELECT * FROM (SELECT 1 AS a) x, (t1, t2)');
        self::assertInstanceOf(SelectStatement::class, $derived);
        self::assertInstanceOf(SelectSpecification::class, $derived->query->body);
        self::assertInstanceOf(DerivedTable::class, $derived->query->body->from[0]);
        self::assertSame('x', $derived->query->body->from[0]->alias);
        self::assertInstanceOf(ParenthesizedTableReference::class, $derived->query->body->from[1]);
        self::assertCount(2, $derived->query->body->from[1]->references);

        $nestedJoin = $parser->parseSingleStatement('SELECT * FROM a JOIN b JOIN c ON b.id = c.id ON a.id = b.id');
        self::assertInstanceOf(SelectStatement::class, $nestedJoin);
        self::assertInstanceOf(SelectSpecification::class, $nestedJoin->query->body);
        $outerJoin = $nestedJoin->query->body->from[0];
        self::assertInstanceOf(JoinedTable::class, $outerJoin);
        self::assertSame('a.id = b.id', $outerJoin->on?->getSql());
        self::assertInstanceOf(JoinedTable::class, $outerJoin->right);
        self::assertSame('b.id = c.id', $outerJoin->right->on?->getSql());
    }

    #[DataProvider('provideJoinTrees')]
    public function testJoinTree(
        string $sql,
        string $expectedTree,
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement($sql);
        $reference = match (true) {
            $statement instanceof SelectStatement && $statement->query->body instanceof SelectSpecification => $statement->query->body->from[0],
            $statement instanceof UpdateStatement => $statement->tables[0],
            $statement instanceof DeleteStatement => $statement->references[0],
            default => self::fail('unexpected statement ' . $statement::class),
        };

        self::assertSame($expectedTree, self::describeTableReference($reference));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideJoinTrees(): iterable
    {
        yield ['SELECT * FROM a CROSS JOIN b LEFT JOIN c ON c.x = a.x', '((a CROSS JOIN b) LEFT JOIN c ON c.x = a.x)'];
        yield ['SELECT * FROM a JOIN b JOIN c ON a.x = c.x', '((a JOIN b) JOIN c ON a.x = c.x)'];
        yield ['SELECT * FROM a JOIN b NATURAL JOIN c', '((a JOIN b) NATURAL JOIN c)'];
        yield ['SELECT * FROM a JOIN b JOIN c ON b.x = c.x ON a.x = b.x', '(a JOIN (b JOIN c ON b.x = c.x) ON a.x = b.x)'];
        yield ['SELECT * FROM a CROSS JOIN b JOIN c JOIN d ON d.x = a.x', '(((a CROSS JOIN b) JOIN c) JOIN d ON d.x = a.x)'];
        yield ['SELECT * FROM a STRAIGHT_JOIN b LEFT JOIN c ON c.x = a.x JOIN d ON d.x = b.x', '(((a STRAIGHT_JOIN b) LEFT JOIN c ON c.x = a.x) JOIN d ON d.x = b.x)'];
        yield ['SELECT * FROM a CROSS JOIN (b LEFT JOIN c ON c.x = b.x)', '(a CROSS JOIN ((b LEFT JOIN c ON c.x = b.x)))'];
        yield ['UPDATE a CROSS JOIN b LEFT JOIN c ON c.x = a.x SET a.y = 1', '((a CROSS JOIN b) LEFT JOIN c ON c.x = a.x)'];
        yield ['DELETE a FROM a CROSS JOIN b LEFT JOIN c ON c.x = a.x', '((a CROSS JOIN b) LEFT JOIN c ON c.x = a.x)'];

        yield [
            "SELECT b.title
            FROM book b
            CROSS JOIN (
                SELECT DISTINCT s.city_id, c.name
                FROM shop s
                JOIN city c ON c.id = s.city_id
                WHERE s.kind = 'retail' AND s.closed_at IS NULL
            ) city_with_shop
            LEFT JOIN price cp
                ON cp.book_id = b.id
                AND cp.scope = 'city'
                AND cp.scope_name = city_with_shop.name
            LEFT JOIN price gp
                ON gp.book_id = b.id
                AND gp.scope = 'global'
            WHERE b.active = 1",
            "(((b CROSS JOIN city_with_shop) LEFT JOIN cp ON cp.book_id = b.id AND cp.scope = 'city' AND cp.scope_name = city_with_shop.name)"
            . " LEFT JOIN gp ON gp.book_id = b.id AND gp.scope = 'global')",
        ];
    }

    public function testJoinMovedToLeftmostTableKeepsItsSourceText(): void
    {
        $statement = TestParser::create()->parseSingleStatement('SELECT * FROM a CROSS JOIN b JOIN c ON c.x = a.x LEFT JOIN d ON d.x = c.x WHERE 1');

        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertInstanceOf(SelectSpecification::class, $statement->query->body);
        $outer = $statement->query->body->from[0];
        self::assertInstanceOf(JoinedTable::class, $outer);
        self::assertSame('a CROSS JOIN b JOIN c ON c.x = a.x LEFT JOIN d ON d.x = c.x', $outer->getSql());
        self::assertInstanceOf(JoinedTable::class, $outer->left);
        self::assertSame('a CROSS JOIN b JOIN c ON c.x = a.x', $outer->left->getSql());
        self::assertInstanceOf(JoinedTable::class, $outer->left->left);
        self::assertSame('a CROSS JOIN b', $outer->left->left->getSql());
    }

    #[DataProvider('provideDeeplyNestedStatements')]
    public function testDeeplyNestedStatementParses(string $sql): void
    {
        self::assertCount(1, TestParser::create()->parse($sql));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideDeeplyNestedStatements(): iterable
    {
        yield ['SELECT ' . self::nest('(SELECT 1)', '(%s + 1)', 24)];
        yield [self::nest('SELECT 1', 'SELECT * FROM ((%s) AS a JOIN b ON 1)', 24)];
        yield ['SELECT ' . self::nest('1', '((SELECT %s) + 1)', 24)];
        yield ['SELECT ' . self::nest('1', 'a IN ((SELECT %s) + 1)', 24)];
        yield ['SELECT ' . self::nest('1', 'INTERVAL(%s) DAY + 1', 24)];
    }

    #[DataProvider('provideDeeplyNestedErrors')]
    public function testDeeplyNestedErrorIsReported(
        string $sql,
        string $expectedMessage,
    ): void
    {
        self::assertSyntaxError(
            static function () use ($sql): void {
                TestParser::create()->parse($sql);
            },
            $expectedMessage,
        );
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideDeeplyNestedErrors(): iterable
    {
        yield ['SELECT ' . self::nest('(SELECT 1 +)', '(%s + 1)', 24), 'at line 1, column 43: expected expression.'];
        yield ['SELECT ' . self::nest('(SELECT 1)', '(%s + 1)', 24) . ')', 'at line 1, column 162: unexpected input after the statement.'];
        yield [self::nest('SELECT 1 +', 'SELECT * FROM ((%s) AS a JOIN b ON 1)', 24), 'at line 1, column 395: expected expression.'];
        yield ['SELECT ' . self::nest('1', 'ADDDATE(a, INTERVAL %s)', 24), 'at line 1, column 489: expected interval unit.'];
    }

    #[DataProvider('provideExpressions')]
    public function testExpressionStructure(
        string $expression,
        string $expectedStructure,
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement("SELECT {$expression}");

        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertInstanceOf(SelectSpecification::class, $statement->query->body);
        self::assertSame($expectedStructure, self::describe($statement->query->body->items[0]->expression));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideExpressions(): iterable
    {
        yield ['a OR b AND c', '(a OR (b AND c))'];
        yield ['a AND b OR c', '((a AND b) OR c)'];
        yield ['a || b && c', '(a OR (b AND c))'];
        yield ['a OR b XOR c', '(a OR (b XOR c))'];
        yield ['NOT a AND b', '((NOT a) AND b)'];
        yield ['NOT a = b', '(NOT (a = b))'];
        yield ['a = b = c', '((a = b) = c)'];
        yield ['a + b * c', '(a + (b * c))'];
        yield ['a * b + c', '((a * b) + c)'];
        yield ['a - b - c', '((a - b) - c)'];
        yield ['a | b & c', '(a | (b & c))'];
        yield ['a + b << c', '((a + b) << c)'];
        yield ['a * b ^ c', '(a * (b ^ c))'];
        yield ['-a * b', '((- a) * b)'];
        yield ['- - a', '(- (- a))'];
        yield ['!a + b', '((! a) + b)'];
        yield ['a = b + c', '(a = (b + c))'];
        yield ['a DIV b MOD c % d', '(((a DIV b) % c) % d)'];
        yield ['a = 1 OR b = 2 AND c = 3', '((a = 1) OR ((b = 2) AND (c = 3)))'];
        yield ['BINARY a = b', '((BINARY a) = b)'];
        yield ['(a OR b) AND c', '(((a OR b)) AND c)'];
    }

    public function testExpressionNodes(): void
    {
        $statement = TestParser::create()->parseSingleStatement(
            'SELECT \'it\\\'s\' "a""b" \'c\', 0x1F, 1.5, 1e3, TRUE, NULL, ?, :name, t.c, `a b`.`c``d`, f(1, 2), db.g(), @v := 3, a || b, DATE \'2026-01-01\', _utf8mb4\'x\', \'a\\nb\\%\\\\\'',
        );

        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertInstanceOf(SelectSpecification::class, $statement->query->body);
        $expressions = array_map(static fn (SelectItem $item): Expression => $item->expression, $statement->query->body->items);

        [$string, $hex, $decimal, $float, $boolean, $null, $positional, $named, $column, $quoted, $call, $qualifiedCall, $assignment, $or, $date, $introduced, $escaped] = $expressions;

        self::assertInstanceOf(Literal::class, $string);
        self::assertSame(LiteralType::String, $string->type);
        self::assertSame('it\'sa"bc', $string->value);

        self::assertInstanceOf(Literal::class, $hex);
        self::assertSame(LiteralType::Hexadecimal, $hex->type);
        self::assertInstanceOf(Literal::class, $decimal);
        self::assertSame(LiteralType::Decimal, $decimal->type);
        self::assertInstanceOf(Literal::class, $float);
        self::assertSame(LiteralType::Float, $float->type);
        self::assertInstanceOf(Literal::class, $boolean);
        self::assertSame(LiteralType::Boolean, $boolean->type);
        self::assertInstanceOf(Literal::class, $null);
        self::assertSame(LiteralType::Null, $null->type);

        self::assertInstanceOf(Placeholder::class, $positional);
        self::assertNull($positional->name);
        self::assertInstanceOf(Placeholder::class, $named);
        self::assertSame('name', $named->name);

        self::assertInstanceOf(Identifier::class, $column);
        self::assertSame(['t', 'c'], $column->parts);
        self::assertInstanceOf(Identifier::class, $quoted);
        self::assertSame(['a b', 'c`d'], $quoted->parts);

        self::assertInstanceOf(PlainFunctionCall::class, $call);
        self::assertSame('F', $call->name);
        self::assertNull($call->schema);
        self::assertCount(2, $call->arguments);
        self::assertInstanceOf(PlainFunctionCall::class, $qualifiedCall);
        self::assertSame('G', $qualifiedCall->name);
        self::assertSame('db', $qualifiedCall->schema);

        self::assertInstanceOf(Assignment::class, $assignment);
        self::assertSame('v', $assignment->variable->name);

        self::assertInstanceOf(BinaryOperation::class, $or);
        self::assertSame(BinaryOperator::Or, $or->operator);
        self::assertSame('||', $or->symbol);

        self::assertInstanceOf(Literal::class, $date);
        self::assertSame(LiteralType::Date, $date->type);
        self::assertSame('2026-01-01', $date->value);

        self::assertInstanceOf(Literal::class, $introduced);
        self::assertSame('x', $introduced->value);
        self::assertSame('_utf8mb4\'x\'', $introduced->getSql());

        self::assertInstanceOf(Literal::class, $escaped);
        self::assertSame("a\nb\\%\\", $escaped->value);
    }

    public function testDataManipulationStatements(): void
    {
        $parser = TestParser::create();

        $insert = $parser->parseSingleStatement('INSERT IGNORE INTO db.t (a, b) VALUES (1, DEFAULT), (?, :b) ON DUPLICATE KEY UPDATE b = VALUES(b)');
        self::assertInstanceOf(InsertStatement::class, $insert);
        self::assertFalse($insert->isReplace);
        self::assertSame([DmlOption::Ignore], $insert->options);
        self::assertSame('db.t', $insert->table->getFullName());
        self::assertNotNull($insert->columns);
        self::assertCount(2, $insert->columns);
        self::assertCount(2, $insert->rows);
        self::assertNull($insert->query);
        self::assertCount(1, $insert->onDuplicateKeyUpdate);
        self::assertSame('b', $insert->onDuplicateKeyUpdate[0]->column->getName());
        self::assertSame('VALUES(b)', $insert->onDuplicateKeyUpdate[0]->value->getSql());

        $insertSelect = $parser->parseSingleStatement('INSERT INTO t SELECT * FROM u');
        self::assertInstanceOf(InsertStatement::class, $insertSelect);
        self::assertNull($insertSelect->columns);
        self::assertNotNull($insertSelect->query);

        $replace = $parser->parseSingleStatement('REPLACE INTO t SET a = 1');
        self::assertInstanceOf(InsertStatement::class, $replace);
        self::assertTrue($replace->isReplace);
        self::assertCount(1, $replace->assignments);

        $update = $parser->parseSingleStatement('UPDATE t SET a = a + 1, b = DEFAULT WHERE c = 1 ORDER BY d LIMIT 5');
        self::assertInstanceOf(UpdateStatement::class, $update);
        self::assertCount(1, $update->tables);
        self::assertInstanceOf(NamedTable::class, $update->tables[0]);
        self::assertCount(2, $update->assignments);
        self::assertSame('c = 1', $update->where?->getSql());
        self::assertSame('5', $update->limit?->count->getSql());

        $multiUpdate = $parser->parseSingleStatement('UPDATE t JOIN u USING (id) SET t.a = u.a');
        self::assertInstanceOf(UpdateStatement::class, $multiUpdate);
        self::assertInstanceOf(JoinedTable::class, $multiUpdate->tables[0]);
        self::assertSame(['id'], $multiUpdate->tables[0]->using);
        self::assertNull($multiUpdate->limit);

        $delete = $parser->parseSingleStatement('DELETE FROM t WHERE a = 1 LIMIT 2');
        self::assertInstanceOf(DeleteStatement::class, $delete);
        self::assertSame('t', $delete->targets[0]->name);
        self::assertSame([], $delete->references);

        $multiDelete = $parser->parseSingleStatement('DELETE a, b.* FROM a JOIN b ON a.id = b.id');
        self::assertInstanceOf(DeleteStatement::class, $multiDelete);
        self::assertCount(2, $multiDelete->targets);
        self::assertCount(1, $multiDelete->references);
    }

    public function testWordsAreIdentifiersOrKeywordsByPosition(): void
    {
        $parser = TestParser::create();

        // not reserved: usable as names
        self::assertCount(1, $parser->parse('SELECT status, comment, date, `select` FROM action WHERE type = 1'));
        // a function name is a function only with the parenthesis right after it
        self::assertCount(1, $parser->parse('SELECT count, max FROM position'));
        // a number followed by letters is a name
        self::assertCount(1, $parser->parse('SELECT 1e, 0x, t.1a FROM t'));
        // a reserved word is a name after a dot
        self::assertCount(1, $parser->parse('SELECT t.order, t.select FROM t'));
        // the server runs a version comment when its own version is not lower
        self::assertCount(1, $parser->parse('SELECT 1 /*!80000 + 1 */ /*!99999 ) nonsense ( */'));
        self::assertCount(2, $parser->parse('SELECT 1 /*!50000 ; SELECT 2 */'));
    }

    #[DataProvider('provideStringLiterals')]
    public function testStringLiteralValue(
        string $literal,
        string $value,
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement("SELECT {$literal}");

        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertInstanceOf(SelectSpecification::class, $statement->query->body);
        $expression = $statement->query->body->items[0]->expression;
        self::assertInstanceOf(Literal::class, $expression);
        self::assertSame($value, $expression->value);
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideStringLiterals(): iterable
    {
        yield 'escaped backslash before b' => ['\'C:\\\\bin\'', 'C:\\bin'];
        yield 'escaped backslash before 0' => ['\'a\\\\0b\'', 'a\\0b'];
        yield 'escaped backslash before Z' => ['\'x\\\\Zy\'', 'x\\Zy'];
        yield 'escaped backslash before escape' => ['\'\\\\\\0\'', "\\\0"];
        yield 'control escapes' => ['\'\\0\\b\\n\\r\\t\\Z\'', "\0\x08\n\r\t\x1A"];
        yield 'wildcard escapes keep the backslash' => ['\'\\%\\_\\\\%\'', '\\%\\_\\%'];
        yield 'other escapes drop the backslash' => ['\'\\a\\x\\1\\é\'', 'ax1é'];
        yield 'quotes in single quotes' => ['\'it\'\'s \\\'q\\\' "d"\'', 'it\'s \'q\' "d"'];
        yield 'quotes in double quotes' => ['"a""b\\"c\'\'d"', 'a"b"c\'\'d'];
        yield 'escaped backslash before doubled quote' => ['\'\\\\\'\'\'', '\\\''];
        yield 'national string' => ['N\'\\\\n\'', '\\n'];
    }

    public function testWordDirectlyNextToDotIsName(): void
    {
        $parser = TestParser::create();

        $select = $parser->parseSingleStatement('SELECT order.id, t .select, null.a, character.b, count.c FROM order.t AS `order`');
        self::assertInstanceOf(SelectStatement::class, $select);
        self::assertInstanceOf(SelectSpecification::class, $select->query->body);
        $parts = array_map(
            static fn (SelectItem $item): array => $item->expression instanceof Identifier ? $item->expression->parts : [],
            $select->query->body->items,
        );
        self::assertSame([['order', 'id'], ['t', 'select'], ['null', 'a'], ['character', 'b'], ['count', 'c']], $parts);
        self::assertInstanceOf(NamedTable::class, $select->query->body->from[0]);
        self::assertSame('order.t', $select->query->body->from[0]->table->getFullName());

        $update = $parser->parseSingleStatement('UPDATE `order` SET order.a = 1');
        self::assertInstanceOf(UpdateStatement::class, $update);
        self::assertSame(['order', 'a'], $update->assignments[0]->column->parts);

        $insert = $parser->parseSingleStatement('INSERT INTO order.t VALUES (1)');
        self::assertInstanceOf(InsertStatement::class, $insert);
        self::assertSame('order.t', $insert->table->getFullName());

        $create = $parser->parseSingleStatement('CREATE TABLE db .select (a INT)');
        self::assertInstanceOf(CreateTableStatement::class, $create);
        self::assertSame('db.select', $create->table->getFullName());

        foreach (['SELECT 1 FROM order . t', 'SELECT 1 FROM order.`t`', 'SELECT t. select FROM t', 'SELECT order.* FROM t', 'SET session.sql_mode = 1'] as $sql) {
            self::assertSyntaxError(static fn (): array => $parser->parse($sql), 'Syntax error ');
        }
    }

    public function testSetValueKeywordStartsExpressionWhenOneFollows(): void
    {
        $parser = TestParser::create();

        self::assertCount(1, $parser->parse('CREATE TRIGGER g BEFORE INSERT ON t FOR EACH ROW SET NEW.a = BINARY NEW.b, NEW.c = ROW(1, 2), NEW.d = ROW'));
        self::assertCount(1, $parser->parse("SET sql_mode = BINARY '', sql_mode = ROW(1, 2) = ROW(1, 2), sql_mode = DEFAULT(a)"));
        self::assertCount(2, $parser->parse('SET binlog_format = ROW, character_set_results = BINARY; SET sql_mode = ON, sql_mode = ALL, sql_mode = SYSTEM, sql_mode = DEFAULT'));

        self::assertSyntaxError(
            static function () use ($parser): void {
                $parser->parse('SET sql_mode = ROW + 1');
            },
            "Syntax error near 'ROW + 1' at line 1, column 16: expected expression.",
        );
    }

    private static function describe(Expression $expression): string
    {
        return match (true) {
            $expression instanceof BinaryOperation => '(' . self::describe($expression->left) . " {$expression->operator->value} " . self::describe($expression->right) . ')',
            $expression instanceof UnaryOperation => "({$expression->operator->value} " . self::describe($expression->operand) . ')',
            $expression instanceof Parenthesized => '(' . self::describe($expression->expression) . ')',
            default => $expression->getSql(),
        };
    }

    /**
     * Puts the text into the wrapper at `%s` again and again.
     */
    private static function nest(
        string $inner,
        string $wrapper,
        int $depth,
    ): string
    {
        for ($i = 0; $i < $depth; $i++) {
            $inner = str_replace('%s', $inner, $wrapper);
        }

        return $inner;
    }

    private static function describeTableReference(TableReference $reference): string
    {
        if ($reference instanceof JoinedTable) {
            $condition = match (true) {
                $reference->on !== null => ' ON ' . (string) preg_replace('~\s+~', ' ', $reference->on->getSql()),
                $reference->using !== [] => ' USING (' . implode(', ', $reference->using) . ')',
                default => '',
            };

            return '(' . self::describeTableReference($reference->left) . " {$reference->type->value} " . self::describeTableReference($reference->right) . $condition . ')';
        }

        return match (true) {
            $reference instanceof ParenthesizedTableReference => '(' . implode(', ', array_map(self::describeTableReference(...), $reference->references)) . ')',
            $reference instanceof NamedTable => $reference->alias ?? $reference->table->name,
            $reference instanceof DerivedTable => (string) $reference->alias,
            default => $reference->getSql(),
        };
    }

    /**
     * @param callable(): mixed $parse
     */
    private static function assertSyntaxError(
        callable $parse,
        string $expectedMessage,
    ): void
    {
        try {
            $parse();
        } catch (SqlSyntaxException $e) {
            self::assertStringContainsString($expectedMessage, $e->getMessage());

            return;
        }

        self::fail("Expected a syntax error with the message: {$expectedMessage}");
    }

}
