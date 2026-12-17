<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParser\SqlSyntaxException;

final class StatementFileTest extends TestCase
{

    #[DataProviderExternal(StatementFile::class, 'provideAccepted')]
    public function testPrintedStatementPrintsToItself(string $sql): void
    {
        $parser = new MySqlParser();
        $printer = new SqlPrinter();

        foreach ($parser->parse($sql) as $statement) {
            $printed = $printer->print($statement);
            $reparsed = $parser->parseSingleStatement($printed);

            self::assertSame($statement->kind, $reparsed->kind);
            self::assertSame($printed, $printer->print($reparsed));
        }
    }

    #[DataProviderExternal(StatementFile::class, 'provideRejected')]
    public function testStatementIsRejected(string $sql): void
    {
        $this->expectException(SqlSyntaxException::class);

        (new MySqlParser())->parse($sql);
    }

}
