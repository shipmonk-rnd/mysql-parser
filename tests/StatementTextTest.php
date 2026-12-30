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
        $printer = new SqlPrinter();
        $statements = $parser->parse($sql);

        self::assertSame($expected, array_map(static fn (Statement $statement): string => $statement->getSql(), $statements));

        foreach ($statements as $statement) {
            self::assertSame($statement->kind, $parser->parseSingleStatement($statement->getSql())->kind);
            self::assertSame($statement->getSql(), $printer->print($statement));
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
        yield 'other statements' => ['SELECT 1; /*!80000 SELECT 2; */; SELECT 3', ['SELECT 1', '/*!80000 SELECT 2; */', 'SELECT 3']];
        yield 'stored program' => ['CREATE PROCEDURE p() /*!80000 BEGIN SELECT 1; */ END', ['CREATE PROCEDURE p() /*!80000 BEGIN SELECT 1; */ END']];
        yield 'no statement' => ['/*!80000 ; */', []];
        yield 'comment that the server does not read' => ['SELECT 1 /*!99999 ; SELECT 2 */', ['SELECT 1 /*!99999 ; SELECT 2 */']];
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
        yield 'second semicolon' => ['/*!80000 SELECT 1;; */', 18];
        yield 'statement after an empty statement' => ['/*!80000 ; */ SELECT 1', 14];
    }

}
