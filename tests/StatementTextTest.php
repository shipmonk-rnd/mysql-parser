<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_map;

final class StatementTextTest extends TestCase
{

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideSemicolonsInVersionComments')]
    public function testSemicolonInVersionCommentIsPartOfStatementText(
        string $sql,
        array $expected,
    ): void
    {
        $parser = TestParser::create();
        $statements = $parser->parse($sql);

        self::assertSame($expected, array_map(static fn (Statement $statement): string => $statement->getSql(), $statements));
        self::assertSame($expected, array_map((new SqlPrinter())->print(...), $statements));
        foreach ($statements as $statement) {
            self::assertSame($statement->kind, $parser->parseSingleStatement($statement->getSql())->kind);
        }
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSemicolonsInVersionComments(): iterable
    {
        yield 'statement in the comment' => ['/*!80000 SELECT 1; */', ['/*!80000 SELECT 1; */']];
        yield 'end of the statement in the comment' => ['SELECT 1 /*!80000 + 1; */', ['SELECT 1 /*!80000 + 1; */']];
        yield 'comments after the semicolon' => ["/*!80000 SELECT 1; # a */\n/* b */ */ /* c */ ;", ["/*!80000 SELECT 1; # a */\n/* b */ */ /* c */"]];
        yield 'comment before the semicolon' => ["/*!80000 SELECT 1 -- a\n; */", ["/*!80000 SELECT 1 -- a\n; */"]];
        yield 'form feed at the end' => ["\f/*!80000 SELECT 1; */\f;SELECT 2\f\0", ['/*!80000 SELECT 1; */', 'SELECT 2']];
        yield 'other statements' => ['SELECT 1; /*!80000 SELECT 2; */; SELECT 3', ['SELECT 1', '/*!80000 SELECT 2; */', 'SELECT 3']];
        yield 'three comments' => ['/*! SELECT 1 */; /*! SELECT 2 */; /*! SELECT 3; */', ['/*! SELECT 1 */', '/*! SELECT 2 */', '/*! SELECT 3; */']];
        yield 'slash before the semicolon' => ['/*!80000 HELP /;*/', ['/*!80000 HELP /;*/']];
        yield 'hint after the semicolon' => ['/*!80000 SELECT * FROM t FOR UPDATE; */ /*+ BKA(t) */', ['/*!80000 SELECT * FROM t FOR UPDATE; */ /*+ BKA(t) */']];
        yield 'stored program' => ['CREATE PROCEDURE p() /*!80000 BEGIN SELECT 1; */ END', ['CREATE PROCEDURE p() /*!80000 BEGIN SELECT 1; */ END']];
        yield 'no statement' => ['/*!80000 ; */', []];
        yield 'comment that the server does not read' => ['SELECT 1 /*!99999 ; SELECT 2 */', ['SELECT 1 /*!99999 ; SELECT 2 */']];
    }

    /**
     * A version comment can start in the inner statement and end after it, or the other way round.
     */
    #[DataProvider('provideInnerStatements')]
    public function testPrintedInnerStatementHasCompleteVersionComments(
        string $sql,
        string $expected,
    ): void
    {
        $parser = TestParser::create();
        $statement = $parser->parseSingleStatement($sql);
        $inner = $statement->find(Statement::class)[1];
        $printed = (new SqlPrinter())->print($inner);

        self::assertSame($expected, $printed);
        self::assertSame($inner->kind, $parser->parseSingleStatement($printed)->kind);
        self::assertStringContainsString($inner->getSql(), $sql);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInnerStatements(): iterable
    {
        yield 'EXPLAIN DELETE' => ['EXPLAIN DELETE FROM t /*!80016 AS old */', 'DELETE FROM t /*!80016 AS old */'];
        yield 'EXPLAIN INSERT' => ['EXPLAIN INSERT INTO t VALUES (1) /*!80019 AS new */', 'INSERT INTO t VALUES (1) /*!80019 AS new */'];
        yield 'EXPLAIN SELECT' => ['EXPLAIN SELECT a FROM t /*!80000 WHERE a = 1 */', 'SELECT a FROM t /*!80000 WHERE a = 1 */'];
        yield 'start before the statement' => ['EXPLAIN /*!80000 SELECT a */ FROM t', '/*!80000 SELECT a */ FROM t'];
        yield 'operator after the end of the comment' => ['EXPLAIN /*!80000 SELECT 1 */*!0', '/*!80000 SELECT 1 */*!0'];
        yield 'asterisk after the end of the comment' => ['EXPLAIN /*!80000 SELECT */* FROM t', '/*!80000 SELECT */* FROM t'];
        yield 'hint after the end of the comment' => ['EXPLAIN /*!80000 SELECT */ /*+ BKA(t) */ a /*!80000 FROM t */', '/*!80000 SELECT */ /*+ BKA(t) */ a /*!80000 FROM t */'];
        yield 'no space after the start and before the end' => ['EXPLAIN /*!80000SELECT 1 */ FROM t', '/*!80000 SELECT 1 */ FROM t'];
        yield 'end directly after the statement' => ['EXPLAIN SELECT 1 /*!80000 + 2*/', 'SELECT 1 /*!80000 + 2 */'];
        yield 'second start in an open comment' => ['EXPLAIN /*! SELECT /*! 1 */', '/*! SELECT /*! 1 */'];
        yield 'comment in the open comment' => ['EXPLAIN /*!80000 SELECT /* a */ 1 */', '/*!80000 SELECT /* a */ 1 */'];
        yield 'statement in the comment' => ['EXPLAIN /*!80000 SELECT a FROM t */', "SELECT a\nFROM t"];
        yield 'body of a stored program' => ['CREATE PROCEDURE p() DELETE FROM t /*!80016 AS old */', 'DELETE FROM t /*!80016 AS old */'];
        yield 'table definition' => ['CREATE PROCEDURE p() CREATE TABLE t (a INT) /*!80000 COMMENT "x" */', 'CREATE TABLE t (a INT) /*!80000 COMMENT "x" */'];
    }

    public function testPrintedStatementKeepsLineCommentAfterVersionComment(): void
    {
        $sql = '/*!80000 SELECT 1 */ -- a';

        self::assertSame($sql, (new SqlPrinter())->print(TestParser::create()->parseSingleStatement($sql)));
    }

    #[DataProvider('provideInputAfterSemicolonInVersionComment')]
    public function testInputAfterSemicolonInVersionCommentIsRejected(
        string $sql,
        int $offset,
    ): void
    {
        try {
            TestParser::create()->parse($sql);
            self::fail('SqlSyntaxException expected');
        } catch (SqlSyntaxException $e) {
            self::assertStringContainsString('unexpected input after a semicolon in a version comment', $e->getMessage());
            self::assertSame($offset, $e->offset);
        }
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideInputAfterSemicolonInVersionComment(): iterable
    {
        yield 'statement in the comment' => ['/*!80000 SELECT 1; SELECT 2 */', 19];
        yield 'statement after the comment' => ['/*!80000 SELECT 1; */ SELECT 2', 22];
        yield 'rest of the statement after the comment' => ['SELECT 1 /*!80000 ; */ + 2', 23];
        // several statements in one query run on the server, but PREPARE rejects the text
        yield 'second start of a comment' => ['/*!80000 SELECT 1; /*!80000 SELECT 2 */', 28];
        yield 'second semicolon' => ['/*!80000 SELECT 1;; */', 18];
        yield 'statement after an empty statement' => ['/*!80000 ; */ SELECT 1', 14];
    }

}
