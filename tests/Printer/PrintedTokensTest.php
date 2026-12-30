<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Printer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Lexer\Lexer;
use ShipMonk\MySqlParser\Lexer\Token;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\StatementFile;
use ShipMonk\MySqlParserTests\TestParser;
use function array_filter;
use function array_map;
use function array_pop;
use function array_values;
use function strlen;

/**
 * A changed space can make other tokens, for example a line comment from two minus signs.
 */
final class PrintedTokensTest extends TestCase
{

    private const TOKENS = [
        'a', "'a'", 'N\'a\'', '1.', '.5', '80000', 'COUNT', 'SELECT',
        '-', '+', '*', '/', '!', '=', '<', '|', ':', '@', '@a', '.', '?', ':a',
    ];

    private const GAPS = [
        '', " \n\t", '/* c */', '/*!80000*/', "# c\n",
    ];

    /**
     * The parser accepts HELP with any tokens after it.
     */
    #[DataProvider('provideTokens')]
    public function testPrintedStatementHasTokensOfSource(string $first): void
    {
        $count = 0;

        foreach (self::TOKENS as $second) {
            foreach (self::GAPS as $gap) {
                $count += self::checkTexts([
                    "HELP {$first}{$gap}{$second}",
                    "/*!80000 HELP {$first}{$gap}{$second};*/",
                    "CREATE PROCEDURE p() HELP {$first}/*!80000 {$gap}{$second} */",
                    "CREATE PROCEDURE p() /*!80000 HELP {$first}{$gap}*/{$second}",
                ]);
            }
        }

        self::assertGreaterThan(50, $count);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTokens(): iterable
    {
        foreach (self::TOKENS as $token) {
            yield $token => [$token];
        }
    }

    /**
     * A comment can contain the start of another comment. All pairs of such comments are between the table and WHERE.
     */
    #[DataProvider('provideComments')]
    public function testPrintedStatementHasTokensOfSourceWithComments(string $first): void
    {
        $count = 0;
        foreach (self::provideComments() as [$second]) {
            $count += self::checkTexts([
                "DELETE FROM t {$first}{$second}WHERE id = 1",
                "EXPLAIN DELETE FROM t {$first} {$second}\nWHERE id = 1",
                "EXPLAIN DELETE FROM t /*!80000 {$first} {$second}\nWHERE id = 1 */",
                "EXPLAIN /*!80000 DELETE FROM t {$first}\n{$second} */ WHERE id = 1",
                "/*!80000 DELETE FROM t {$first} {$second}WHERE id = 1; */ {$first}",
            ]);
        }

        self::assertGreaterThan(10, $count);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideComments(): iterable
    {
        yield 'version comment' => ['/*!80000 */'];
        yield 'version comment with a comment' => ["/*!80000 # /* \n */"];
        yield 'version comment with a start of a version comment' => ['/*!80000 /*!80000 */'];
        yield 'version comment with a skipped version comment' => ['/*!80000 /*!99999 # */ */'];

        foreach (['', '#', '--', '-- ', '/*', '/*!80000', '/*!99999', '/*!', '/*+', '*/', "'", '/'] as $content) {
            foreach (["/* {$content} */", "/*{$content}\n/*/", "# {$content}\n", "-- {$content}\n", "/*!99999 {$content} */", "/*+ {$content} */"] as $comment) {
                yield $comment => [$comment];
            }
        }
    }

    /**
     * Compares the tokens of the innermost statement
     *
     * @param list<string> $texts
     * @return int number of the texts that the parser accepts
     */
    private static function checkTexts(array $texts): int
    {
        $parser = TestParser::create();
        $printer = new SqlPrinter();
        $count = 0;

        foreach ($texts as $sql) {
            try {
                $statements = $parser->parseSingleStatement($sql)->find(Statement::class);
            } catch (SqlSyntaxException $e) { // the lexer reads no valid statement from this text
                continue;
            }

            $statement = array_pop($statements);
            self::assertNotNull($statement);
            $printed = $printer->print($statement);
            $expected = self::getTokensOf($statement, $sql);
            self::assertSame($expected, self::getTokens($printed), "{$sql}\n{$printed}");
            $count++;
        }

        return $count;
    }

    /**
     * Statements that the printer writes from their source text
     */
    #[DataProviderExternal(StatementFile::class, 'provideAccepted')]
    public function testPrintedSourceTextHasTokensOfSource(
        string $sql,
        string $sqlMode,
    ): void
    {
        $options = TestParser::createOptions($sqlMode);
        $printer = new SqlPrinter();

        foreach ((new MySqlParser($options))->parse($sql) as $statement) {
            if ($statement instanceof SelectStatement) {
                self::assertSame(self::getTokensOf($statement, $sql, $options), self::getTokens($printer->print($statement), $options));
            }

            // the comment prevents that the printer writes a table or index statement from its structure
            $commented = (new MySqlParser($options))->parseSingleStatement("/* c */ {$statement->getSql()}");
            self::assertSame(self::getTokensOf($commented, "/* c */ {$statement->getSql()}", $options), self::getTokens($printer->print($commented), $options));
        }
    }

    /**
     * Tokens of the whole source text that are in the range of the statement
     *
     * @return list<array{TokenType, string, string}>
     */
    private static function getTokensOf(
        Statement $statement,
        string $sql,
        ?ParserOptions $options = null,
    ): array
    {
        $tokens = (new Lexer($options ?? TestParser::createOptions()))->tokenize($sql);
        $tokens = array_values(array_filter(
            $tokens,
            static fn (Token $token): bool => $token->type !== TokenType::End && $token->offset >= $statement->getStartOffset() && $token->offset + strlen($token->text) <= $statement->getEndOffset(),
        ));

        return self::describe($tokens);
    }

    /**
     * @return list<array{TokenType, string, string}>
     */
    private static function getTokens(
        string $sql,
        ?ParserOptions $options = null,
    ): array
    {
        $tokens = (new Lexer($options ?? TestParser::createOptions()))->tokenize($sql);
        array_pop($tokens);

        return self::describe($tokens);
    }

    /**
     * @param list<Token> $tokens
     * @return list<array{TokenType, string, string}>
     */
    private static function describe(array $tokens): array
    {
        return array_map(static fn (Token $token): array => [$token->type, $token->text, $token->upper], $tokens);
    }

}
