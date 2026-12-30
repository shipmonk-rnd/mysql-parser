<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_keys;
use function array_map;
use function get_object_vars;
use function is_array;

final class StatementFileTest extends TestCase
{

    /**
     * ANSI_QUOTES makes `"sql_mode"` an identifier, but the server does not accept it here. Without the mode, it is a string.
     */
    private const REJECTED_WITH_EACH_SQL_MODE = 'SELECT @@"sql_mode"';

    #[DataProviderExternal(StatementFile::class, 'provideAccepted')]
    public function testPrintedStatementPrintsToItself(
        string $sql,
        string $sqlMode,
    ): void
    {
        $options = TestParser::createOptions($sqlMode);
        $parser = new MySqlParser($options);
        $printer = new SqlPrinter();

        foreach ($parser->parse($sql) as $statement) {
            $printed = $printer->print($statement);
            $reparsed = $parser->parseSingleStatement($printed);

            self::assertSame($statement->kind, $reparsed->kind);
            self::assertSame($printed, $printer->print($reparsed));
        }
    }

    public function testAcceptedStatementsHaveEachKind(): void
    {
        $missingKinds = [];
        foreach (StatementKind::cases() as $kind) {
            $missingKinds[$kind->name] = true;
        }
        foreach (StatementFile::provideAccepted() as [$sql, $sqlMode]) {
            foreach (TestParser::create($sqlMode)->parse($sql) as $statement) {
                foreach ($statement->find(Statement::class) as $nested) {
                    unset($missingKinds[$nested->kind->name]);
                }
            }
        }

        self::assertSame([], array_keys($missingKinds));
    }

    #[DataProviderExternal(StatementFile::class, 'provideRejected')]
    public function testStatementIsRejected(
        string $sql,
        string $sqlMode,
    ): void
    {
        $this->expectException(SqlSyntaxException::class);

        TestParser::create($sqlMode)->parse($sql);
    }

    #[DataProviderExternal(StatementFile::class, 'provideAcceptedWithSqlMode')]
    public function testSqlModeChangesResultOfAcceptedStatement(
        string $sql,
        string $sqlMode,
    ): void
    {
        $statements = TestParser::create($sqlMode)->parse($sql);

        try {
            $defaultStatements = TestParser::create()->parse($sql);
        } catch (SqlSyntaxException $e) {
            $defaultStatements = null;
        }

        self::assertNotSame(self::getPublicTree($defaultStatements), self::getPublicTree($statements));
    }

    /**
     * The options are in a private property of each node, thus a comparison of the nodes always finds a difference.
     */
    private static function getPublicTree(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::getPublicTree(...), $value);
        }
        if ($value instanceof Node) {
            return [$value::class, array_map(self::getPublicTree(...), get_object_vars($value))];
        }

        return $value;
    }

    #[DataProviderExternal(StatementFile::class, 'provideRejectedWithSqlMode')]
    public function testStatementRejectedWithSqlModeIsAcceptedByDefault(string $sql): void
    {
        if ($sql === self::REJECTED_WITH_EACH_SQL_MODE) {
            $this->expectException(SqlSyntaxException::class);
        }

        self::assertCount(1, TestParser::create()->parse($sql));
    }

}
