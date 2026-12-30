<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Ddl\TableOptionValueKind;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class TableOptionTest extends TestCase
{

    #[DataProvider('provideAutoextendSizes')]
    public function testAutoextendSize(
        string $sql,
        string $value,
        TableOptionValueKind $kind,
        string $printed,
    ): void
    {
        $option = self::parseOption("AUTOEXTEND_SIZE = {$sql}");

        self::assertSame([$value, $kind], [$option->value, $option->valueKind]);
        self::assertSame("AUTOEXTEND_SIZE = {$sql}", $option->getSql());
        self::assertSame("CREATE TABLE t (\n    a INT\n) AUTOEXTEND_SIZE {$printed}", self::printOption("AUTOEXTEND_SIZE = {$sql}"));
    }

    /**
     * @return iterable<string, array{string, string, TableOptionValueKind, string}>
     */
    public static function provideAutoextendSizes(): iterable
    {
        foreach (['4194304', '0x400000', '4M', '1g', 'M', 'k'] as $size) {
            yield $size => [$size, $size, TableOptionValueKind::Number, $size];
            if ($size !== '4194304' && $size !== '0x400000') {
                yield "`{$size}`" => ["`{$size}`", $size, TableOptionValueKind::Number, $size];
            }
        }
        foreach ([' 4M', "\t4M", '+4M', ' +8M', '-0M', '+0k'] as $size) {
            yield "`{$size}`" => ["`{$size}`", $size, TableOptionValueKind::Name, "`{$size}`"];
        }
    }

    /**
     * The server stops at these sizes with error 1531 or 1532, which are not syntax errors, thus they are not in rejected.sql.
     */
    #[DataProvider('provideInvalidSizes')]
    public function testInvalidAutoextendSize(string $sql): void
    {
        $this->expectException(SqlSyntaxException::class);
        $this->expectExceptionMessage("near '{$sql}' at line 1, column 42: expected size, a number or a number with K, M or G.");

        self::parseOption("AUTOEXTEND_SIZE = {$sql}");
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideInvalidSizes(): iterable
    {
        yield ['banana'];
        yield ['`banana`'];
        yield ['4T'];
        yield ['4MB'];
        yield ['`4`'];
        yield ['`4 M`'];
        yield ['` M`'];
        yield ['`+M`'];
        yield ['`-4M`'];
    }

    public function testUnionHoldsItsTablesOnlyAsNodes(): void
    {
        $oneTable = self::parseOption('UNION = (`a, b`)');
        $twoTables = self::parseOption('UNION = (a, s.b)');

        self::assertSame([TableOptionValueKind::TableList, ''], [$oneTable->valueKind, $oneTable->value]);
        self::assertSame(['a, b'], array_map(static fn (TableName $table): string => $table->getFullName(), $oneTable->tables));
        self::assertSame('', $twoTables->value);
        self::assertSame(['a', 's.b'], array_map(static fn (TableName $table): string => $table->getFullName(), $twoTables->tables));
        self::assertSame("CREATE TABLE t (\n    a INT\n) UNION (`a, b`)", self::printOption('UNION = (`a, b`)'));
        self::assertSame("CREATE TABLE t (\n    a INT\n) UNION (a, s.b)", self::printOption('UNION = (a, s.b)'));
    }

    private static function parseOption(string $sql): TableOption
    {
        $statement = TestParser::create()->parseSingleStatement("CREATE TABLE t (a INT) {$sql}");
        self::assertInstanceOf(CreateTableStatement::class, $statement);

        return $statement->options[0];
    }

    private static function printOption(string $sql): string
    {
        return (new SqlPrinter())->print(TestParser::create()->parseSingleStatement("CREATE TABLE t (a INT) {$sql}"));
    }

}
