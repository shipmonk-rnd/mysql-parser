<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Printer;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterCheck;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterConstraint;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ChangeColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ColumnPosition;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\KeywordActionKind;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\ModifyColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\RenameColumn;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetColumnDefault;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\CreateIndexStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableAsQuery;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableLikeStatement;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\DropTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\GeneratedColumn;
use ShipMonk\MySqlParser\Ast\Ddl\IndexDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\IndexKind;
use ShipMonk\MySqlParser\Ast\Ddl\IndexPart;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\HashPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\PartitioningClause;
use ShipMonk\MySqlParser\Ast\Ddl\TableElement;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\PlainFunctionCall;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Query\SelectItem;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Statement\CallStatement;
use ShipMonk\MySqlParser\Ast\Statement\DeleteStatement;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;
use function array_reverse;
use function strlen;
use function substr;

final class SqlPrinterTest extends TestCase
{

    #[DataProvider('provideStatements')]
    public function testPrint(
        string $sql,
        string $expected,
    ): void
    {
        $parser = TestParser::create();
        $printer = new SqlPrinter();

        $printed = $printer->print($parser->parseSingleStatement($sql));

        self::assertSame($expected, $printed);
        self::assertSame($expected, $printer->print($parser->parseSingleStatement($printed)), 'The printed text must print to itself.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideStatements(): iterable
    {
        yield 'create table' => [
            "create table if not exists `order item` (`id` bigint unsigned auto_increment not null, name varchar(255) character set utf8mb4 default null collate `utf8mb4_bin`, price decimal(10,2) default '0.00' not null comment 'it''s a price', state enum('a','b'), created datetime(6) default current_timestamp(6) on update current_timestamp(6), total int as (id+1) stored, doc json default (json_object()), primary key(`id`), unique index UNIQ_1 (name, price), key idx_name (name(10) desc) using btree comment 'c', fulltext key ft (name), constraint FK_1 foreign key (id) references `other` (id) on delete cascade, check (price > 0)) default character set utf8mb4 collate `utf8mb4_unicode_ci` engine = InnoDB row_format = dynamic comment = 'c' auto_increment=5",
            <<<'SQL'
                CREATE TABLE IF NOT EXISTS `order item` (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT null,
                    price DECIMAL(10, 2) NOT NULL DEFAULT '0.00' COMMENT 'it''s a price',
                    state ENUM('a', 'b'),
                    created DATETIME(6) DEFAULT current_timestamp(6) ON UPDATE current_timestamp(6),
                    total INT GENERATED ALWAYS AS (id+1) STORED,
                    doc JSON DEFAULT (json_object()),
                    PRIMARY KEY (id),
                    UNIQUE INDEX UNIQ_1 (name, price),
                    INDEX idx_name (name(10) DESC) USING BTREE COMMENT 'c',
                    FULLTEXT INDEX ft (name),
                    CONSTRAINT FK_1 FOREIGN KEY (id) REFERENCES other (id) ON DELETE CASCADE,
                    CHECK (price > 0)
                ) CHARACTER SET utf8mb4, COLLATE utf8mb4_unicode_ci, ENGINE InnoDB, ROW_FORMAT DYNAMIC, COMMENT 'c', AUTO_INCREMENT 5
                SQL,
        ];

        yield 'create table without options' => [
            'CREATE TABLE test (id INT)',
            "CREATE TABLE test (\n    id INT\n)",
        ];

        yield 'create table like' => [
            'create temporary table t like db.u',
            'CREATE TEMPORARY TABLE t LIKE db.u',
        ];

        yield 'create table from query' => [
            'CREATE TABLE t (a INT) IGNORE AS SELECT a FROM u WHERE a > 1',
            "CREATE TABLE t (\n    a INT\n)\nIGNORE\nAS SELECT a\nFROM u\nWHERE a > 1",
        ];

        yield 'create table with partitions' => [
            'CREATE TABLE t (id INT) ENGINE=InnoDB PARTITION BY HASH (id)   PARTITIONS 4',
            "CREATE TABLE t (\n    id INT\n) ENGINE InnoDB PARTITION BY HASH (id) PARTITIONS 4",
        ];

        yield 'alter table' => [
            "alter table account add external_uuid binary(16) default null comment '(DC2Type:uuid)' after id, add column (a int, b int), drop column old, drop index idx, add constraint FK_1 foreign key (a_id) references a (id), add unique (code), add primary key (id), modify flag tinyint(1) not null first, change column a b int, rename index a to b, rename column c to d, alter column e set default 5, alter f drop default, drop foreign key FK_2, drop primary key, engine=InnoDB, comment='x', algorithm=inplace, lock=none",
            <<<'SQL'
                ALTER TABLE account
                    ADD COLUMN external_uuid BINARY(16) DEFAULT null COMMENT '(DC2Type:uuid)' AFTER id,
                    ADD COLUMN a INT,
                    ADD COLUMN b INT,
                    DROP COLUMN old,
                    DROP INDEX idx,
                    ADD CONSTRAINT FK_1 FOREIGN KEY (a_id) REFERENCES a (id),
                    ADD UNIQUE INDEX (code),
                    ADD PRIMARY KEY (id),
                    MODIFY COLUMN flag TINYINT(1) NOT NULL FIRST,
                    CHANGE COLUMN a b INT,
                    RENAME INDEX a TO b,
                    RENAME COLUMN c TO d,
                    ALTER COLUMN e SET DEFAULT 5,
                    ALTER COLUMN f DROP DEFAULT,
                    DROP FOREIGN KEY FK_2,
                    DROP PRIMARY KEY,
                    ENGINE InnoDB,
                    COMMENT 'x',
                    ALGORITHM INPLACE,
                    LOCK NONE
                SQL,
        ];

        yield 'alter table with other actions' => [
            'ALTER TABLE t FORCE, CONVERT TO CHARSET utf8mb4, RENAME AS u, WITHOUT VALIDATION, ORDER BY a,  b DESC',
            "ALTER TABLE t\n    FORCE,\n    CONVERT TO CHARACTER SET utf8mb4,\n    RENAME TO u,\n    WITHOUT VALIDATION,\n    ORDER BY a, b DESC",
        ];

        yield 'alter table partitions' => [
            'ALTER TABLE t DROP   PARTITION p0, p1',
            "ALTER TABLE t\n    DROP PARTITION p0, p1",
        ];

        yield 'alter table without action' => [
            'ALTER TABLE t REMOVE PARTITIONING',
            "ALTER TABLE t\nREMOVE PARTITIONING",
        ];

        yield 'create index' => [
            'create unique index idx using btree on t (a, b(10) desc, (lower(c))) comment \'x\' algorithm=inplace lock=none',
            "CREATE UNIQUE INDEX idx ON t (a, b(10) DESC, (lower(c))) USING BTREE COMMENT 'x' ALGORITHM INPLACE LOCK NONE",
        ];

        yield 'drop index' => [
            'drop index idx on db.t lock=none algorithm=inplace',
            'DROP INDEX idx ON db.t ALGORITHM INPLACE LOCK NONE',
        ];

        yield 'drop table' => [
            'drop temporary table if exists a, `b c` cascade',
            'DROP TEMPORARY TABLE IF EXISTS a, `b c` CASCADE',
        ];

        yield 'rename table' => [
            'rename table a to b, c to d',
            'RENAME TABLE a TO b, c TO d',
        ];

        yield 'truncate table' => [
            'truncate t',
            'TRUNCATE TABLE t',
        ];

        yield 'names are quoted when needed' => [
            'CREATE TABLE `select` (`from` INT, `a-b` INT, `1a` INT, `plain` INT, `comment` INT, `x``y` INT)',
            "CREATE TABLE `select` (\n    `from` INT,\n    `a-b` INT,\n    `1a` INT,\n    plain INT,\n    comment INT,\n    `x``y` INT\n)",
        ];

        yield 'strings are escaped' => [
            'CREATE TABLE t (a INT COMMENT "it\'s a \\\\ \n line") COMMENT \'x\'\'y\'',
            "CREATE TABLE t (\n    a INT COMMENT 'it''s a \\\\ \\n line'\n) COMMENT 'x''y'",
        ];

        yield 'query clauses start on new lines' => [
            'SELECT a.id, b.name AS n, COUNT(*) c FROM foo a INNER JOIN bar b ON a.id = b.a_id LEFT JOIN baz z USING (x) WHERE a.x = 1 AND (b.y IN (SELECT y FROM q WHERE q.z = 1) OR z.q IS NULL) GROUP BY a.id HAVING c > 1 ORDER BY a.id DESC LIMIT 10 OFFSET 5',
            <<<'SQL'
                SELECT a.id, b.name AS n, COUNT(*) c
                FROM foo a
                    INNER JOIN bar b ON a.id = b.a_id
                    LEFT JOIN baz z USING (x)
                WHERE a.x = 1 AND (b.y IN (SELECT y FROM q WHERE q.z = 1) OR z.q IS NULL)
                GROUP BY a.id
                HAVING c > 1
                ORDER BY a.id DESC
                LIMIT 10 OFFSET 5
                SQL,
        ];

        yield 'query keeps function names and text' => [
            "SELECT LEFT(a, 2),   RIGHT(b, 1), 'FROM x  WHERE' FROM t WHERE c = :value",
            "SELECT LEFT(a, 2), RIGHT(b, 1), 'FROM x  WHERE'\nFROM t\nWHERE c = :value",
        ];

        yield 'join keyword as select option' => [
            'SELECT STRAIGHT_JOIN a FROM t STRAIGHT_JOIN u ON t.id = u.id',
            "SELECT STRAIGHT_JOIN a\nFROM t\n    STRAIGHT_JOIN u ON t.id = u.id",
        ];

        yield 'set operations' => [
            'WITH c AS (SELECT 1) SELECT * FROM c UNION ALL SELECT 2 ORDER BY 1',
            "WITH c AS (SELECT 1)\nSELECT *\nFROM c\nUNION ALL SELECT 2\nORDER BY 1",
        ];

        yield 'insert from query' => [
            'INSERT INTO t (a, b) SELECT x, y FROM u WHERE z = 1',
            "INSERT INTO t (a, b)\nSELECT x, y\nFROM u\nWHERE z = 1",
        ];

        yield 'insert stays on one line' => [
            "INSERT INTO permission (permission,   label) VALUES ('web.x', 'Label'),\n ('b', :x) ON DUPLICATE KEY UPDATE label = VALUES(label)",
            "INSERT INTO permission (permission, label) VALUES ('web.x', 'Label'), ('b', :x) ON DUPLICATE KEY UPDATE label = VALUES(label)",
        ];

        yield 'update stays on one line' => [
            "UPDATE t\nSET a = 1\nWHERE b IN (SELECT b FROM u)",
            'UPDATE t SET a = 1 WHERE b IN (SELECT b FROM u)',
        ];

        yield 'other statement stays on one line' => [
            'SET   FOREIGN_KEY_CHECKS=0',
            'SET FOREIGN_KEY_CHECKS=0',
        ];

        yield 'statement with a comment keeps its text' => [
            "ALTER TABLE t /* why */ ADD COLUMN a INT,\n    ALGORITHM=INSTANT",
            'ALTER TABLE t /* why */ ADD COLUMN a INT, ALGORITHM=INSTANT',
        ];

        yield 'statement with a version comment keeps its text' => [
            'ALTER TABLE t ADD COLUMN a INT /*!80023 INVISIBLE */',
            'ALTER TABLE t ADD COLUMN a INT /*!80023 INVISIBLE */',
        ];

        yield 'optimizer hint is kept' => [
            'SELECT /*+ MAX_EXECUTION_TIME(1000) */ a FROM t',
            "SELECT /*+ MAX_EXECUTION_TIME(1000) */ a\nFROM t",
        ];

        yield 'line comment after a multi-line block comment' => [
            "DELETE FROM ref /* a,\n b */# note\nWHERE id = 1",
            "DELETE FROM ref /* a,\n b */# note\nWHERE id = 1",
        ];

        yield 'double dash comment after a block comment' => [
            "DELETE FROM ref /* a */-- note\n  WHERE id = 1",
            "DELETE FROM ref /* a */-- note\nWHERE id = 1",
        ];

        yield 'line comment after a version comment' => [
            "UPDATE ref SET a = 1 /*!80000 WHERE id < 4 */# note\nAND b = 2",
            "UPDATE ref SET a = 1 /*!80000 WHERE id < 4 */# note\nAND b = 2",
        ];

        yield 'double dash comment with a control character' => [
            "SELECT id FROM ref --\x01 note\nWHERE id = 1",
            "SELECT id FROM ref --\x01 note\nWHERE id = 1",
        ];

        yield 'line comment that contains a block comment end' => [
            "DELETE FROM ref /*!80000 -- a */\nWHERE id = 1 */",
            "DELETE FROM ref /*!80000 -- a */\nWHERE id = 1 */",
        ];

        yield 'hash in a block comment is not a line comment' => [
            "SELECT id FROM ref /* a\n # b */\nWHERE id = 1",
            "SELECT id FROM ref /* a\n # b */ WHERE id = 1",
        ];

        yield 'alter table keeps the order of options and actions' => [
            'ALTER TABLE x DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci, CONVERT TO CHARACTER SET utf8mb4',
            "ALTER TABLE x\n    CHARACTER SET utf8mb4,\n    COLLATE utf8mb4_unicode_ci,\n    CONVERT TO CHARACTER SET utf8mb4",
        ];

        yield 'alter table with options between actions' => [
            "ALTER TABLE x ENGINE=InnoDB, ADD COLUMN c INT, COMMENT 'x', DROP INDEX i, ORDER BY id",
            "ALTER TABLE x\n    ENGINE InnoDB,\n    ADD COLUMN c INT,\n    COMMENT 'x',\n    DROP INDEX i,\n    ORDER BY id",
        ];

        yield 'keyword after a dot stays on its line' => [
            'SELECT t.from, t.select FROM t INNER JOIN t AS u ON u.left = t.right WHERE t.where = 1 GROUP BY t.from, t.select, t.group HAVING t.group > 0 UNION SELECT t.union, t.limit FROM t ORDER BY 1 LIMIT 1',
            <<<'SQL'
                SELECT t.from, t.select
                FROM t
                    INNER JOIN t AS u ON u.left = t.right
                WHERE t.where = 1
                GROUP BY t.from, t.select, t.group
                HAVING t.group > 0
                UNION SELECT t.union, t.limit
                FROM t
                ORDER BY 1
                LIMIT 1
                SQL,
        ];

        yield 'key part with a length on a function name' => [
            'CREATE TABLE x (`count` TEXT, `now` VARCHAR(20), INDEX i (`count`(10), `now`), UNIQUE KEY u (`now`(5) DESC))',
            "CREATE TABLE x (\n    count TEXT,\n    now VARCHAR(20),\n    INDEX i (`count`(10), now),\n    UNIQUE INDEX u (`now`(5) DESC)\n)",
        ];

        yield 'index with a length on a function name' => [
            'CREATE INDEX i ON x (`trim`(3), `max`(2))',
            'CREATE INDEX i ON x (`trim`(3), `max`(2))',
        ];

        yield 'added index with a length on a function name' => [
            'ALTER TABLE x ADD INDEX (`position`(3))',
            "ALTER TABLE x\n    ADD INDEX (`position`(3))",
        ];

        yield 'column check before references' => [
            "CREATE TABLE c1 (a INT NOT NULL COMMENT 'x' CONSTRAINT c CHECK (a > 0) NOT ENFORCED CHECK (a < 9) REFERENCES p (a) ON DELETE CASCADE)",
            "CREATE TABLE c1 (\n    a INT NOT NULL COMMENT 'x' CONSTRAINT c CHECK (a > 0) NOT ENFORCED CHECK (a < 9) REFERENCES p (a) ON DELETE CASCADE\n)",
        ];

        yield 'added column check before references' => [
            'ALTER TABLE c1 ADD COLUMN a INT CHECK (a > 0) REFERENCES p (a)',
            "ALTER TABLE c1\n    ADD COLUMN a INT CHECK (a > 0) REFERENCES p (a)",
        ];

        yield 'names that are charset introducers are quoted' => [
            'CREATE TABLE `_binary` (`_utf8mb4` INT, `_Latin1` INT, _foo INT, INDEX `_utf8` (`_utf8mb4`))',
            "CREATE TABLE `_binary` (\n    `_utf8mb4` INT,\n    `_Latin1` INT,\n    _foo INT,\n    INDEX `_utf8` (`_utf8mb4`)\n)",
        ];

        yield 'name that ends with a line break is quoted' => [
            "CREATE TABLE ce (a INT, CONSTRAINT `c\n` CHECK (a > 0))",
            "CREATE TABLE ce (\n    a INT,\n    CONSTRAINT `c\n` CHECK (a > 0)\n)",
        ];

        yield 'column with a primary key and a unique key' => [
            'CREATE TABLE k1 (a INT UNIQUE PRIMARY KEY, b INT UNIQUE KEY, c INT UNIQUE)',
            "CREATE TABLE k1 (\n    a INT PRIMARY KEY UNIQUE,\n    b INT UNIQUE,\n    c INT UNIQUE\n)",
        ];

        yield 'column with key and unique key' => [
            'CREATE TABLE k2 (a INT UNIQUE KEY KEY)',
            "CREATE TABLE k2 (\n    a INT PRIMARY KEY UNIQUE\n)",
        ];
    }

    public function testIndentIsConfigurable(): void
    {
        $statement = TestParser::create()->parseSingleStatement('ALTER TABLE test ADD COLUMN name VARCHAR(255), ALGORITHM=INSTANT');

        self::assertSame("ALTER TABLE test\nADD COLUMN name VARCHAR(255),\nALGORITHM INSTANT", (new SqlPrinter(indent: ''))->print($statement));
        self::assertSame("ALTER TABLE test\n\tADD COLUMN name VARCHAR(255),\n\tALGORITHM INSTANT", (new SqlPrinter(indent: "\t"))->print($statement));
    }

    #[DataProvider('provideStatementsWithOptions')]
    public function testPrintWithOptions(
        ParserOptions $options,
        string $sql,
        string $expected,
    ): void
    {
        $parser = new MySqlParser($options);
        $printer = new SqlPrinter(indent: '');

        self::assertSame($expected, $printer->print($parser->parseSingleStatement($sql)));
        self::assertSame($expected, $printer->print($parser->parseSingleStatement($expected)), 'The printed text must print to itself.');
    }

    /**
     * @return iterable<string, array{ParserOptions, string, string}>
     */
    public static function provideStatementsWithOptions(): iterable
    {
        yield 'NO_BACKSLASH_ESCAPES: backslash stays' => [
            new ParserOptions(TestParser::SERVER_VERSION, noBackslashEscapes: true),
            "create table t (a char(9) default '\\' comment 'it''s C:\\n -- \\')",
            "CREATE TABLE t (\na CHAR(9) DEFAULT '\\' COMMENT 'it''s C:\\n -- \\'\n)",
        ];

        yield 'NO_BACKSLASH_ESCAPES: line break stays' => [
            new ParserOptions(TestParser::SERVER_VERSION, noBackslashEscapes: true),
            "alter table t comment 'a\nb'",
            "ALTER TABLE t\nCOMMENT 'a\nb'",
        ];

        yield 'ANSI_QUOTES: names get backticks' => [
            new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true),
            'create table "t" ("a" int, "b""c" int as ("a" + 1), key "select" ("b""c"))',
            "CREATE TABLE t (\na INT,\n`b\"c` INT GENERATED ALWAYS AS (\"a\" + 1),\nINDEX `select` (`b\"c`)\n)",
        ];

        yield 'ANSI_QUOTES: comment start in a name' => [
            new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true),
            'select   "a\\", "-- b"   from t',
            "select \"a\\\", \"-- b\"\nfrom t",
        ];

        yield 'IGNORE_SPACE: function names get backticks' => [
            new ParserOptions(TestParser::SERVER_VERSION, ignoreSpace: true),
            'create table `count` (`max` int, `adddate` int, key `min` (`max`), foreign key (`max`) references `sum` (a))',
            "CREATE TABLE `count` (\n`max` INT,\nadddate INT,\nINDEX `min` (`max`),\nFOREIGN KEY (`max`) REFERENCES `sum` (a)\n)",
        ];

        yield 'server version: comment that the server does not read stays' => [
            new ParserOptions('8.0.36'),
            'create table t (a int /*!80037 invisible */)',
            'create table t (a int /*!80037 invisible */ )',
        ];
    }

    #[DataProvider('provideNotEnforcedActions')]
    public function testNotEnforcedCannotBePrintedWithHighNotPrecedence(AlterAction $action): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('MySQL 8.0 does not accept NOT ENFORCED with HIGH_NOT_PRECEDENCE.');

        (new SqlPrinter(options: new ParserOptions(TestParser::SERVER_VERSION, highNotPrecedence: true)))->print(self::createAlterTable($action));
    }

    /**
     * @return iterable<string, array{AlterAction}>
     */
    public static function provideNotEnforcedActions(): iterable
    {
        yield 'ALTER CHECK' => [new AlterCheck('c', enforced: false)];
        yield 'ALTER CONSTRAINT' => [new AlterConstraint('c', enforced: false)];
    }

    /**
     * @param callable(SqlPrinter): string $print
     */
    #[DataProvider('provideNodesOfParserWithOtherOptions')]
    public function testNodeOfParserWithOtherOptionsCannotBePrinted(
        callable $print,
        string $class,
        string $differences,
        ?ParserOptions $printerOptions = null,
    ): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Cannot print {$class}: the options of the parser and of the printer are different ({$differences}). The printer needs no options for a parsed node.");

        $print(new SqlPrinter(options: $printerOptions ?? TestParser::createOptions()));
    }

    /**
     * @return array<string, array{0: callable(SqlPrinter): string, 1: string, 2: string, 3?: ParserOptions}>
     *
     * @throws SqlSyntaxException
     */
    public static function provideNodesOfParserWithOtherOptions(): array
    {
        $cases = [];
        $options = new ParserOptions(TestParser::SERVER_VERSION, noBackslashEscapes: true);
        $parser = new MySqlParser($options);
        $difference = 'noBackslashEscapes';

        $statements = [
            "CREATE TABLE t (a CHAR(9) DEFAULT 'C:\\t')",
            'ALTER TABLE t DROP COLUMN a',
            'CREATE INDEX i ON t (a)',
            'DROP INDEX i ON t',
            'DROP TABLE t',
            'RENAME TABLE t TO u',
            'TRUNCATE TABLE t',
            'SELECT 1',
            'INSERT INTO t SELECT 1',
            'DELETE FROM t',
            'DELETE FROM t /* comment */',
            'COMMIT',
        ];
        foreach ($statements as $sql) {
            $statement = $parser->parseSingleStatement($sql);

            $cases[$sql] = [static fn (SqlPrinter $printer): string => $printer->print($statement), $statement::class, $difference];
        }

        $table = $parser->parseSingleStatement("CREATE TABLE s.t (a CHAR(9) DEFAULT 'C:\\t', b INT AS (a + 1), KEY i (a), CHECK (a > 1)) COMMENT 'C:\\t' PARTITION BY HASH (a) SELECT 1");
        self::assertInstanceOf(CreateTableStatement::class, $table);
        [$column, $generatedColumn, $index] = $table->elements;
        self::assertInstanceOf(ColumnDefinition::class, $column);
        self::assertInstanceOf(ColumnDefinition::class, $generatedColumn);
        self::assertInstanceOf(IndexDefinition::class, $index);
        self::assertNotNull($column->default);
        self::assertNotNull($generatedColumn->generated);
        self::assertNotNull($table->partitioning);
        self::assertNotNull($table->asQuery);

        $parts = [
            'table name' => [new DropTableStatement(temporary: false, ifExists: false, tables: [$table->table], behavior: null), $table->table],
            'column' => [self::createTable([$column]), $column],
            'index' => [self::createTable([$index]), $index],
            'table option' => [self::createTable(options: $table->options), $table->options[0]],
            'partitioning' => [self::createTable(partitioning: $table->partitioning), $table->partitioning],
            'query with its duplicate handling' => [self::createTable(asQuery: $table->asQuery), $table->asQuery],
            'query' => [self::createTable(asQuery: new CreateTableAsQuery($table->asQuery->query, null)), $table->asQuery->query],
            'table to copy' => [new CreateTableLikeStatement(new TableName(null, 't'), temporary: false, ifNotExists: false, likeTable: $table->table), $table->table],
            'generated column' => [self::createTable([self::createGeneratedColumn($generatedColumn->generated)]), $generatedColumn->generated],
            'expression of a generated column' => [self::createTable([self::createGeneratedColumn(new GeneratedColumn($generatedColumn->generated->expression, null))]), $generatedColumn->generated->expression],
            'literal in a new action' => [self::createAlterTable(new SetColumnDefault('a', $column->default)), $column->default],
            'expression in a new action' => [self::createAlterTable(new SetColumnDefault('a', $generatedColumn->generated->expression)), $generatedColumn->generated->expression],
        ];
        foreach ($parts as $name => [$statement, $part]) {
            $cases["new statement with a parsed {$name}"] = [static fn (SqlPrinter $printer): string => $printer->print($statement), $part::class, $difference];
        }

        $cases['printColumnDefinition()'] = [static fn (SqlPrinter $printer): string => $printer->printColumnDefinition($column), ColumnDefinition::class, $difference];
        $cases['printObjectName()'] = [static fn (SqlPrinter $printer): string => $printer->printObjectName($table->table), TableName::class, $difference];

        $defaultTable = TestParser::create()->parseSingleStatement('CREATE TABLE t (b INT)');
        self::assertInstanceOf(CreateTableStatement::class, $defaultTable);
        $mixed = self::createTable([$defaultTable->elements[0], $column]);

        $cases['parts of two parsers, options of the first one'] = [static fn (SqlPrinter $printer): string => $printer->print($mixed), ColumnDefinition::class, $difference];
        $cases['parts of two parsers, options of the second one'] = [static fn (SqlPrinter $printer): string => $printer->print($mixed), ColumnDefinition::class, $difference, $options];

        $ansi = (new MySqlParser(ParserOptions::fromSqlMode('8.0.34', 'ANSI')))->parseSingleStatement('DROP TABLE t');

        $cases['more differences'] = [static fn (SqlPrinter $printer): string => $printer->print($ansi), DropTableStatement::class, 'serverVersion, ansiQuotes, pipesAsConcat, ignoreSpace'];

        return $cases;
    }

    public function testSuffixOfServerVersionIsNotDifference(): void
    {
        $statement = (new MySqlParser(new ParserOptions('8.0.40-log')))->parseSingleStatement('DROP TABLE t');

        self::assertSame('DROP TABLE t', (new SqlPrinter(options: new ParserOptions('8.0.40')))->print($statement));
    }

    public function testEachPrintUsesOptionsOfItsStatement(): void
    {
        $sql = "CREATE TABLE `count` (a CHAR(9) DEFAULT 'C:\\t')";
        $backslash = (new MySqlParser(new ParserOptions(TestParser::SERVER_VERSION, noBackslashEscapes: true, ignoreSpace: true)))->parseSingleStatement($sql);
        $default = TestParser::create()->parseSingleStatement($sql);
        self::assertInstanceOf(CreateTableStatement::class, $backslash);
        self::assertInstanceOf(CreateTableStatement::class, $default);
        self::assertInstanceOf(ColumnDefinition::class, $backslash->elements[0]);
        self::assertInstanceOf(ColumnDefinition::class, $default->elements[0]);

        $printer = new SqlPrinter(indent: '');

        for ($i = 0; $i < 2; $i++) {
            self::assertSame("CREATE TABLE `count` (\na CHAR(9) DEFAULT 'C:\\t'\n)", $printer->print($backslash));
            self::assertSame("CREATE TABLE count (\na CHAR(9) DEFAULT 'C:\\t'\n)", $printer->print($default));
            self::assertSame("a CHAR(9) DEFAULT 'C:\\t'", $printer->printColumnDefinition($backslash->elements[0]));
            self::assertSame("a CHAR(9) DEFAULT 'C:\\t'", $printer->printColumnDefinition($default->elements[0]));
            self::assertSame('`count`', $printer->printObjectName($backslash->table));
            self::assertSame('count', $printer->printObjectName($default->table));

            // a new statement takes the options of its parsed part, also for the names that no parser created
            self::assertSame("CREATE TABLE t (\na CHAR(9) DEFAULT 'C:\\t'\n)", $printer->print(self::createTable([$backslash->elements[0]])));
            self::assertSame(
                "ALTER TABLE t\nRENAME COLUMN `max` TO b,\nCOMMENT '\\'",
                $printer->print(new AlterTableStatement(
                    new TableName(null, 't'),
                    [new RenameColumn('max', 'b')],
                    [self::parseTableComment(new ParserOptions(TestParser::SERVER_VERSION, noBackslashEscapes: true, ignoreSpace: true))],
                    null,
                    null,
                    null,
                    null,
                )),
            );
        }
    }

    private static function parseTableComment(ParserOptions $options): TableOption
    {
        $statement = (new MySqlParser($options))->parseSingleStatement("ALTER TABLE t COMMENT '\\'");
        self::assertInstanceOf(AlterTableStatement::class, $statement);

        return $statement->options[0];
    }

    public function testPartsOfParsersWithDifferentOptionsCannotBePrinted(): void
    {
        $first = TestParser::create()->parseSingleStatement('CREATE TABLE t (a INT)');
        $second = TestParser::create('ANSI_QUOTES')->parseSingleStatement('CREATE TABLE t (b INT)');
        self::assertInstanceOf(CreateTableStatement::class, $first);
        self::assertInstanceOf(CreateTableStatement::class, $second);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Cannot print ' . ColumnDefinition::class . ': parsers with different options (ansiQuotes) created the parts of the statement.');

        (new SqlPrinter())->print(self::createTable([$first->elements[0], $second->elements[0]]));
    }

    /**
     * @param callable(SqlPrinter): string $print
     */
    #[DataProvider('provideValuesWithoutParsedNode')]
    public function testValueWithoutParsedNodeNeedsOptions(
        callable $print,
        string $expected,
        string $expectedMessage,
    ): void
    {
        self::assertSame($expected, $print(new SqlPrinter(options: TestParser::createOptions())));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($expectedMessage . ' Give the printer the options: new SqlPrinter(options: $options).');

        $print(new SqlPrinter());
    }

    /**
     * @return iterable<string, array{callable(SqlPrinter): string, string, string}>
     */
    public static function provideValuesWithoutParsedNode(): iterable
    {
        $statement = self::createAlterTable(new RenameColumn('a', 'b'));
        $name = new TableName('s', 't');

        yield 'statement' => [static fn (SqlPrinter $printer): string => $printer->print($statement), "ALTER TABLE t\n    RENAME COLUMN a TO b", 'Cannot print ' . AlterTableStatement::class . ': the parser created no part of it.'];
        yield 'object name' => [static fn (SqlPrinter $printer): string => $printer->printObjectName($name), 's.t', 'Cannot print ' . TableName::class . ': the parser created no part of it.'];
        yield 'name' => [static fn (SqlPrinter $printer): string => $printer->printName('a b'), '`a b`', 'Cannot print a name or a string without options.'];
        yield 'string' => [static fn (SqlPrinter $printer): string => $printer->printString('a'), "'a'", 'Cannot print a name or a string without options.'];
    }

    #[DataProvider('provideStatementsThatCannotBePrinted')]
    public function testStatementThatCannotBePrinted(
        Statement $statement,
        string $expectedMessage,
    ): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($expectedMessage);

        (new SqlPrinter(options: TestParser::createOptions()))->print($statement);
    }

    /**
     * @return iterable<string, array{Statement, string}>
     */
    public static function provideStatementsThatCannotBePrinted(): iterable
    {
        $table = new TableName(null, 't');
        $one = new Literal(LiteralType::Integer, '1', null);
        $query = new QueryExpression(null, new SelectSpecification([], [new SelectItem($one, null)], null, [], null, [], false, null, [], null), [], null, null, []);
        $column = new IndexPart('a', null, null, null);

        yield 'SELECT' => [new SelectStatement($query), 'Cannot print ' . SelectStatement::class . ' that the parser did not create.'];

        yield 'DELETE' => [new DeleteStatement(null, [], [$table], null, [], [], null, [], null, null), 'Cannot print ' . DeleteStatement::class . ' that the parser did not create.'];

        yield 'INSERT ... VALUES' => [self::createInsert($table, [[$one]], null), 'Cannot print ' . InsertStatement::class . ' that the parser did not create.'];

        yield 'INSERT ... SELECT' => [self::createInsert($table, [], $query), 'Cannot print ' . InsertStatement::class . ' that the parser did not create.'];

        yield 'generic statement' => [new GenericStatement(StatementKind::Show, isChecked: false, parts: [], returnsRowset: false), 'Cannot print ' . GenericStatement::class . ' that the parser did not create.'];

        yield 'query of CREATE TABLE' => [self::createTable(asQuery: new CreateTableAsQuery($query, null)), 'Cannot print ' . QueryExpression::class . ' that the parser did not create.'];

        yield 'partitioning' => [self::createTable(partitioning: new PartitioningClause(new HashPartitioning(new Literal(LiteralType::Integer, '1', null), linear: false), null, null, null, [])), 'Cannot print ' . PartitioningClause::class . ' that the parser did not create.'];

        yield 'expression' => [
            self::createAlterTable(new SetColumnDefault('a', new PlainFunctionCall('NOW', [], null))),
            'Cannot print ' . PlainFunctionCall::class . ' that the parser did not create.',
        ];

        yield 'number without a value' => [
            self::createAlterTable(new SetColumnDefault('a', new Literal(LiteralType::Integer, '', null))),
            'Cannot print ' . Literal::class . ' without a value.',
        ];

        yield 'keyword action' => [self::createAlterTable(new KeywordAction(KeywordActionKind::Force)), 'Cannot print ' . KeywordAction::class . ' that the parser did not create.'];

        yield 'CREATE INDEX of a primary key' => [
            new CreateIndexStatement(self::createIndex(IndexKind::PrimaryKey, null, $column), $table, null, null),
            'CREATE INDEX cannot create a primary key.',
        ];

        yield 'CREATE INDEX without a name' => [
            new CreateIndexStatement(self::createIndex(IndexKind::Unique, null, $column), $table, null, null),
            'CREATE INDEX needs an index name.',
        ];

        yield 'empty index part' => [
            new CreateIndexStatement(self::createIndex(IndexKind::Index, 'i', new IndexPart(null, null, null, null)), $table, null, null),
            'Index part has neither a column nor an expression.',
        ];

        yield 'expression with a prefix length' => [
            self::createTable([new IndexDefinition(IndexKind::Index, null, null, [new IndexPart(null, $one, '5', null)], null, null, null, null, null, null, null)]),
            'An index part with an expression has no prefix length.',
        ];
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testChangedColumnCannotHaveReference(bool $isRename): void
    {
        $parsed = TestParser::create()->parseSingleStatement('CREATE TABLE t (a INT REFERENCES u (id))');
        self::assertInstanceOf(CreateTableStatement::class, $parsed);
        $column = $parsed->getColumns()[0];

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CHANGE COLUMN and MODIFY COLUMN cannot have REFERENCES. Use AddForeignKey.');

        (new SqlPrinter())->print(self::createAlterTable($isRename ? new ChangeColumn('b', $column, null) : new ModifyColumn($column, null)));
    }

    #[DataProvider('provideLiterals')]
    public function testPrintsLiteralBuiltWithoutParser(
        LiteralType $type,
        string $value,
        string $expected,
    ): void
    {
        $statement = self::createAlterTable(new SetColumnDefault('a', new Literal($type, $value, null)));

        self::assertSame("ALTER TABLE t\n    ALTER COLUMN a SET DEFAULT {$expected}", (new SqlPrinter(options: TestParser::createOptions()))->print($statement));
    }

    /**
     * @return iterable<array{LiteralType, string, string}>
     */
    public static function provideLiterals(): iterable
    {
        yield [LiteralType::String, "it's", "'it''s'"];
        yield [LiteralType::String, '', "''"];
        yield [LiteralType::Integer, '0', '0'];
        yield [LiteralType::Decimal, '1.50', '1.50'];
        yield [LiteralType::Float, '1e3', '1e3'];
        yield [LiteralType::Hexadecimal, '0x41', '0x41'];
        yield [LiteralType::Bit, "b'01'", "b'01'"];
        yield [LiteralType::Boolean, 'TRUE', 'TRUE'];
        yield [LiteralType::Null, 'NULL', 'NULL'];
    }

    #[DataProvider('provideVersionComments')]
    public function testCompletesVersionCommentOfParsedPart(
        string $sql,
        string $expected,
    ): void
    {
        $parsed = TestParser::create()->parseSingleStatement($sql);
        self::assertInstanceOf(CreateTableStatement::class, $parsed);

        $statement = self::createTable($parsed->elements, partitioning: $parsed->partitioning, asQuery: $parsed->asQuery);

        self::assertSame($expected, (new SqlPrinter())->print($statement));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideVersionComments(): iterable
    {
        yield 'comment ends after the expression' => ['CREATE TABLE t (a INT CHECK (1 /*!80000 + 1 */))', "CREATE TABLE t (\n    a INT CHECK (1 /*!80000 + 1 */)\n)"];

        yield 'comment starts before the expression' => ['CREATE TABLE t (a INT CHECK (/*!80000 1 + */ 2))', "CREATE TABLE t (\n    a INT CHECK (/*! 1 + */ 2)\n)"];

        yield 'comment is inside the expression' => ['CREATE TABLE t (a INT CHECK (1 /*!80000 + 1 */ + 2))', "CREATE TABLE t (\n    a INT CHECK (1 /*!80000 + 1 */ + 2)\n)"];

        yield 'two comments' => [
            'CREATE TABLE t (a INT CHECK (/*!80000 1 + */ 2 /*!80000 + 3 */))',
            "CREATE TABLE t (\n    a INT CHECK (/*! 1 + */ 2 /*!80000 + 3 */)\n)",
        ];

        yield 'partitioning' => [
            'CREATE TABLE t (a INT) PARTITION BY HASH (a) /*!50100 PARTITIONS 4 */',
            "CREATE TABLE t (\n    a INT\n) PARTITION BY HASH (a) /*!50100 PARTITIONS 4 */",
        ];

        yield 'query' => ['CREATE TABLE t AS SELECT 1 /*!80000 + 1 */', "CREATE TABLE t\nAS SELECT 1 /*!80000 + 1 */"];
    }

    /**
     * @param list<TableElement> $elements
     * @param list<TableOption>  $options
     */
    private static function createTable(
        array $elements = [],
        array $options = [],
        ?PartitioningClause $partitioning = null,
        ?CreateTableAsQuery $asQuery = null,
    ): CreateTableStatement
    {
        return new CreateTableStatement(new TableName(null, 't'), false, false, $elements, $options, $partitioning, $asQuery);
    }

    private static function createGeneratedColumn(GeneratedColumn $generated): ColumnDefinition
    {
        return new ColumnDefinition(
            name: 'g',
            type: new DataType('INT', [], values: [], attributes: [], charset: null),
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

    private static function createAlterTable(AlterAction $action): AlterTableStatement
    {
        return new AlterTableStatement(new TableName(null, 't'), [$action], [], null, null, null, null);
    }

    private static function createIndex(
        IndexKind $kind,
        ?string $name,
        IndexPart $part,
    ): IndexDefinition
    {
        return new IndexDefinition($kind, null, $name, [$part], null, null, null, null, null, null, null);
    }

    /**
     * @param list<list<Expression>> $rows
     */
    private static function createInsert(
        TableName $table,
        array $rows,
        ?QueryExpression $query,
    ): InsertStatement
    {
        return new InsertStatement(false, [], $table, [], null, $rows, [], $query, null, [], null);
    }

    public function testWritesColumnDefaultExpressionInParentheses(): void
    {
        $parser = TestParser::create();
        $select = $parser->parseSingleStatement("SELECT b + 1, -1, (b + 1), NOW(), -TRUE, -'1'");
        self::assertInstanceOf(SelectStatement::class, $select);
        self::assertInstanceOf(SelectSpecification::class, $select->query->body);
        $values = array_map(static fn (SelectItem $item): Expression => $item->expression, $select->query->body->items);

        self::assertSame(
            ['(b + 1)', '-1', '(b + 1)', '(NOW())', '(-TRUE)', "(-'1')"],
            array_map(static function (Expression $value) use ($parser): string {
                $printed = (new SqlPrinter())->print(self::createAlterTable(new SetColumnDefault('a', $value)));
                self::assertSame($printed, (new SqlPrinter())->print($parser->parseSingleStatement($printed)));

                return substr($printed, strlen("ALTER TABLE t\n    ALTER COLUMN a SET DEFAULT "));
            }, $values),
        );
    }

    public function testPrintsHandBuiltLiteralWithKeywordOrCharset(): void
    {
        $literals = [
            "DATE '2026-01-01'" => new Literal(LiteralType::Date, '2026-01-01', null),
            "TIME '10:00:00'" => new Literal(LiteralType::Time, '10:00:00', null),
            "TIMESTAMP '2026-01-01 10:00:00'" => new Literal(LiteralType::Timestamp, '2026-01-01 10:00:00', null),
            "_latin1 'it''s'" => new Literal(LiteralType::String, "it's", 'latin1'),
            '_latin1 0x41' => new Literal(LiteralType::Hexadecimal, '0x41', 'latin1'),
        ];

        foreach ($literals as $expected => $literal) {
            $printed = (new SqlPrinter(options: TestParser::createOptions()))->print(self::createAlterTable(new SetColumnDefault('a', $literal)));

            self::assertSame("ALTER TABLE t\n    ALTER COLUMN a SET DEFAULT {$expected}", $printed);
            self::assertSame($printed, (new SqlPrinter())->print(TestParser::create()->parseSingleStatement($printed)));
        }
    }

    public function testPrintsObjectNames(): void
    {
        $parser = TestParser::create();
        $printer = new SqlPrinter();

        $call = $parser->parseSingleStatement('CALL `order`.`p q`(1)');
        self::assertInstanceOf(CallStatement::class, $call);
        self::assertSame('`order`.`p q`', $printer->printObjectName($call->procedure));

        $table = $parser->parseSingleStatement('SELECT * FROM `select`')->find(TableName::class)[0];
        self::assertSame('`select`', $printer->printObjectName($table));

        $create = $parser->parseSingleStatement('CREATE TABLE s.t (a INT)');
        self::assertInstanceOf(CreateTableStatement::class, $create);
        self::assertSame('s.t', $printer->printObjectName($create->table));
    }

    public function testPrintsStatementsBuiltFromParsedParts(): void
    {
        $parser = TestParser::create();
        $printer = new SqlPrinter();

        $alter = $parser->parseSingleStatement('ALTER TABLE t ADD COLUMN b INT NOT NULL DEFAULT 0, ALGORITHM=INSTANT');
        self::assertInstanceOf(AlterTableStatement::class, $alter);
        $addColumn = $alter->actions[0];
        self::assertInstanceOf(AddColumn::class, $addColumn);

        $positioned = new AlterTableStatement(
            $alter->table,
            [
                new AddColumn($addColumn->column, new ColumnPosition(after: 'a')),
                new AddColumn($addColumn->column, new ColumnPosition(after: null)),
            ],
            $alter->options,
            $alter->algorithm,
            $alter->lock,
            $alter->validation,
            $alter->partitioning,
        );

        self::assertSame(
            "ALTER TABLE t\n    ADD COLUMN b INT NOT NULL DEFAULT 0 AFTER a,\n    ADD COLUMN b INT NOT NULL DEFAULT 0 FIRST,\n    ALGORITHM INSTANT",
            $printer->print($positioned),
        );

        $create = $parser->parseSingleStatement('CREATE TABLE t (a INT, b INT, PRIMARY KEY (a)) ENGINE=InnoDB');
        self::assertInstanceOf(CreateTableStatement::class, $create);

        $reordered = new CreateTableStatement(
            $create->table,
            $create->temporary,
            $create->ifNotExists,
            array_reverse($create->elements),
            $create->options,
            $create->partitioning,
            $create->asQuery,
        );

        self::assertSame("CREATE TABLE t (\n    PRIMARY KEY (a),\n    b INT,\n    a INT\n) ENGINE InnoDB", $printer->print($reordered));
    }

    public function testPrintsOptionsOfAlterTableBuiltFromParsedPartsInSourceOrder(): void
    {
        $alter = TestParser::create()->parseSingleStatement('ALTER TABLE t DEFAULT CHARSET utf8mb4, CONVERT TO CHARACTER SET utf8mb4, ADD COLUMN b INT, ENGINE=InnoDB');
        self::assertInstanceOf(AlterTableStatement::class, $alter);
        $addColumn = $alter->actions[1];
        self::assertInstanceOf(AddColumn::class, $addColumn);

        $positioned = new AlterTableStatement(
            $alter->table,
            [$alter->actions[0], new AddColumn($addColumn->column, new ColumnPosition(after: 'a'))],
            $alter->options,
            $alter->algorithm,
            $alter->lock,
            $alter->validation,
            $alter->partitioning,
        );

        self::assertSame(
            "ALTER TABLE t\n    CHARACTER SET utf8mb4,\n    CONVERT TO CHARACTER SET utf8mb4,\n    ADD COLUMN b INT AFTER a,\n    ENGINE InnoDB",
            (new SqlPrinter())->print($positioned),
        );
    }

}
