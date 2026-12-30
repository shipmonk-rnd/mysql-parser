<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Ddl\TableOptionValueKind;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class TableOptionTest extends TestCase
{

    #[DataProvider('provideAutoextendSizes')]
    public function testAutoextendSize(
        string $sql,
        string $value,
    ): void
    {
        $option = self::parseOption("AUTOEXTEND_SIZE = {$sql}");

        self::assertSame([$value, TableOptionValueKind::Number], [$option->value, $option->valueKind]);
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideAutoextendSizes(): iterable
    {
        yield ['4194304', '4194304'];
        yield ['0x400000', '0x400000'];
        yield ['4M', '4M'];
        yield ['1g', '1g'];
        yield ['`4096K`', '4096K'];
    }

    /**
     * The server stops at these sizes with error 1531, which is not a syntax error, thus they are not in rejected.sql.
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
    }

    public function testUnionHoldsItsTablesOnlyAsNodes(): void
    {
        $oneTable = self::parseOption('UNION = (`a, b`)');
        $twoTables = self::parseOption('UNION = (a, s.b)');

        self::assertSame([TableOptionValueKind::TableList, ''], [$oneTable->valueKind, $oneTable->value]);
        self::assertSame(['a, b'], array_map(static fn (TableName $table): string => $table->getFullName(), $oneTable->tables));
        self::assertSame('', $twoTables->value);
        self::assertSame(['a', 's.b'], array_map(static fn (TableName $table): string => $table->getFullName(), $twoTables->tables));
    }

    private static function parseOption(string $sql): TableOption
    {
        $statement = TestParser::create()->parseSingleStatement("CREATE TABLE t (a INT) {$sql}");
        self::assertInstanceOf(CreateTableStatement::class, $statement);

        return $statement->options[0];
    }

}
