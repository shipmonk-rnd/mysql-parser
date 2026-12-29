<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParser\SqlSyntaxException;

final class StatementFileTest extends TestCase
{

    #[DataProviderExternal(StatementFile::class, 'provideAccepted')]
    public function testPrintedStatementPrintsToItself(
        string $sql,
        string $sqlMode,
    ): void
    {
        $options = ParserOptions::fromSqlMode($sqlMode);
        $parser = new MySqlParser($options);
        $printer = new SqlPrinter(options: $options);

        foreach ($parser->parse($sql) as $statement) {
            $printed = $printer->print($statement);
            $reparsed = $parser->parseSingleStatement($printed);

            self::assertSame($statement->kind, $reparsed->kind);
            self::assertSame($printed, $printer->print($reparsed));
        }
    }

    #[DataProviderExternal(StatementFile::class, 'provideRejected')]
    public function testStatementIsRejected(
        string $sql,
        string $sqlMode,
    ): void
    {
        $this->expectException(SqlSyntaxException::class);

        (new MySqlParser(ParserOptions::fromSqlMode($sqlMode)))->parse($sql);
    }

    #[DataProviderExternal(StatementFile::class, 'provideAcceptedWithSqlMode')]
    public function testSqlModeChangesResultOfAcceptedStatement(
        string $sql,
        string $sqlMode,
    ): void
    {
        $statements = (new MySqlParser(ParserOptions::fromSqlMode($sqlMode)))->parse($sql);

        try {
            $defaultStatements = (new MySqlParser())->parse($sql);
        } catch (SqlSyntaxException $e) {
            $defaultStatements = null;
        }

        self::assertNotEquals($defaultStatements, $statements);
    }

    #[DataProviderExternal(StatementFile::class, 'provideRejectedWithSqlMode')]
    public function testStatementRejectedWithSqlModeIsAcceptedByDefault(string $sql): void
    {
        self::assertCount(1, (new MySqlParser())->parse($sql));
    }

}
