<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;

final class ParserOptionsTest extends TestCase
{

    public function testDefaults(): void
    {
        $options = TestParser::createOptions();

        self::assertSame('8.0.40', $options->serverVersion);
        self::assertFalse($options->ansiQuotes);
        self::assertFalse($options->pipesAsConcat);
        self::assertFalse($options->noBackslashEscapes);
        self::assertFalse($options->highNotPrecedence);
        self::assertFalse($options->ignoreSpace);
    }

    #[DataProvider('provideSqlModes')]
    public function testFromSqlMode(
        string $sqlMode,
        ParserOptions $expected,
    ): void
    {
        self::assertEquals($expected, TestParser::createOptions($sqlMode));
    }

    /**
     * @return iterable<string, array{string, ParserOptions}>
     */
    public static function provideSqlModes(): iterable
    {
        $ansi = new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true, pipesAsConcat: true, ignoreSpace: true);

        yield 'empty' => ['', TestParser::createOptions()];
        yield 'default of the server' => ['ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION', TestParser::createOptions()];
        yield 'other modes without an effect' => ['ALLOW_INVALID_DATES,NOT_USED,NO_AUTO_VALUE_ON_ZERO,NO_DIR_IN_CREATE,NO_UNSIGNED_SUBTRACTION,PAD_CHAR_TO_FULL_LENGTH,REAL_AS_FLOAT,STRICT_ALL_TABLES,TIME_TRUNCATE_FRACTIONAL', TestParser::createOptions()];
        yield 'TRADITIONAL' => ['TRADITIONAL', TestParser::createOptions()];
        yield 'ANSI_QUOTES' => ['ANSI_QUOTES', new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true)];
        yield 'PIPES_AS_CONCAT' => ['PIPES_AS_CONCAT', new ParserOptions(TestParser::SERVER_VERSION, pipesAsConcat: true)];
        yield 'NO_BACKSLASH_ESCAPES' => ['NO_BACKSLASH_ESCAPES', new ParserOptions(TestParser::SERVER_VERSION, noBackslashEscapes: true)];
        yield 'HIGH_NOT_PRECEDENCE' => ['HIGH_NOT_PRECEDENCE', new ParserOptions(TestParser::SERVER_VERSION, highNotPrecedence: true)];
        yield 'IGNORE_SPACE' => ['IGNORE_SPACE', new ParserOptions(TestParser::SERVER_VERSION, ignoreSpace: true)];
        yield 'ANSI' => ['ANSI', $ansi];
        yield 'ANSI as the server gives it' => ['REAL_AS_FLOAT,PIPES_AS_CONCAT,ANSI_QUOTES,IGNORE_SPACE,ONLY_FULL_GROUP_BY,ANSI', $ansi];
        yield 'letter case' => ['ansi_Quotes,strict_all_tables', new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true)];
        yield 'empty items' => [',ANSI_QUOTES,,IGNORE_SPACE,', new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true, ignoreSpace: true)];
        yield 'repeated mode' => ['ANSI_QUOTES,ANSI_QUOTES', new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true)];
    }

    public function testFromSqlModeIgnoresSpacesAroundNames(): void
    {
        self::assertEquals(new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true, ignoreSpace: true), TestParser::createOptions(" ANSI_QUOTES , IGNORE_SPACE\n"));
    }

    #[DataProvider('provideUnknownSqlModes')]
    public function testUnknownSqlMode(
        string $sqlMode,
        string $unknownName,
    ): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("MySQL 8.0 does not know the sql_mode '{$unknownName}'.");

        TestParser::createOptions($sqlMode);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUnknownSqlModes(): iterable
    {
        yield 'typing error' => ['STRICT_TRANS_TABLES,ansi_quote', 'ANSI_QUOTE'];
        yield 'space in place of a comma' => ['ANSI_QUOTES IGNORE_SPACE', 'ANSI_QUOTES IGNORE_SPACE'];
        yield 'number' => ['4', '4'];
        yield 'removed in MySQL 8.0' => ['NO_AUTO_CREATE_USER', 'NO_AUTO_CREATE_USER'];
        yield 'NO_KEY_OPTIONS, removed in MySQL 8.0' => ['NO_KEY_OPTIONS', 'NO_KEY_OPTIONS'];
        yield 'combination that was removed in MySQL 8.0' => ['ORACLE', 'ORACLE'];
        yield 'DB2, removed in MySQL 8.0' => ['DB2', 'DB2'];
    }

    public function testFromSqlModeRejectsSwappedArguments(): void
    {
        $this->expectException(LogicException::class);

        ParserOptions::fromSqlMode('ANSI_QUOTES', TestParser::SERVER_VERSION);
    }

    public function testServerVersion(): void
    {
        self::assertSame('8.0.34', (new ParserOptions('8.0.34'))->serverVersion);
        self::assertSame('8.0.99', (new ParserOptions('8.0.99'))->serverVersion);
        self::assertSame('8.0.40-0ubuntu0.22.04.1', (new ParserOptions('8.0.40-0ubuntu0.22.04.1'))->serverVersion);
        self::assertEquals(new ParserOptions('8.0.34', ansiQuotes: true), ParserOptions::fromSqlMode('8.0.34', 'ANSI_QUOTES'));
    }

    #[DataProvider('provideVersionComments')]
    public function testServerVersionDecidesIfVersionCommentIsRead(
        string $serverVersion,
        string $sql,
        bool $isRead,
    ): void
    {
        $parser = new MySqlParser(new ParserOptions($serverVersion));

        self::assertCount($isRead ? 2 : 1, $parser->parseSingleStatement($sql)->find(Literal::class));
    }

    /**
     * @return iterable<array{string, string, bool}>
     */
    public static function provideVersionComments(): iterable
    {
        yield ['8.0.40', 'SELECT 1 /*!80040 , 2 */', true];
        yield ['8.0.40', 'SELECT 1 /*!80041 , 2 */', false];
        yield ['8.0.34', 'SELECT 1 /*!80034 , 2 */', true];
        yield ['8.0.34', 'SELECT 1 /*!80035 , 2 */', false];
        yield ['8.0.34-log', 'SELECT 1 /*!80035 , 2 */', false];
        yield ['8.0.34', 'SELECT 1 /*!50700 , 2 */', true];
        yield ['8.0.34', 'SELECT 1 /*! , 2 */', true];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideDifferences')]
    public function testDifferences(
        ParserOptions $options,
        array $expected,
    ): void
    {
        self::assertSame($expected, $options->getDifferences(TestParser::createOptions()));
        self::assertSame($expected, TestParser::createOptions()->getDifferences($options));
    }

    /**
     * @return iterable<string, array{ParserOptions, list<string>}>
     */
    public static function provideDifferences(): iterable
    {
        yield 'none' => [TestParser::createOptions(), []];
        yield 'suffix of the version' => [new ParserOptions('8.0.40-log'), []];
        yield 'version' => [new ParserOptions('8.0.39'), ['serverVersion']];
        yield 'ANSI_QUOTES' => [new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true), ['ansiQuotes']];
        yield 'PIPES_AS_CONCAT' => [new ParserOptions(TestParser::SERVER_VERSION, pipesAsConcat: true), ['pipesAsConcat']];
        yield 'NO_BACKSLASH_ESCAPES' => [new ParserOptions(TestParser::SERVER_VERSION, noBackslashEscapes: true), ['noBackslashEscapes']];
        yield 'HIGH_NOT_PRECEDENCE' => [new ParserOptions(TestParser::SERVER_VERSION, highNotPrecedence: true), ['highNotPrecedence']];
        yield 'IGNORE_SPACE' => [new ParserOptions(TestParser::SERVER_VERSION, ignoreSpace: true), ['ignoreSpace']];
        yield 'ANSI' => [TestParser::createOptions('ANSI'), ['ansiQuotes', 'pipesAsConcat', 'ignoreSpace']];
    }

    #[DataProvider('provideUnsupportedServerVersions')]
    public function testUnsupportedServerVersion(string $serverVersion): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Server version '{$serverVersion}' is not supported, expected 8.0.34 or a newer 8.0 version. For another server, give the nearest supported version.");

        new ParserOptions($serverVersion);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideUnsupportedServerVersions(): iterable
    {
        yield ['8.0.33'];
        yield ['8.0.33-log'];
        yield ['8.0.4'];
        yield ['8.4.0'];
        yield ['5.7.44'];
        yield ['10.11.6-MariaDB'];
        yield ['8.0'];
        yield ['80040'];
        yield ['8.0.400'];
        yield ['8.0.40 '];
        yield ["8.0.40\n"];
        yield [''];
    }

}
