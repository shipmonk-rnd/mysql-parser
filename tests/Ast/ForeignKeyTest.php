<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\ForeignKeyColumn;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class ForeignKeyTest extends TestCase
{

    public function testColumnsKeepLengthAndDirection(): void
    {
        $statement = TestParser::create()->parseSingleStatement('CREATE TABLE t (a INT, s TEXT, FOREIGN KEY (a desc, s(10), `count`(3) ASC, b) REFERENCES u (a, s, c, b))');
        self::assertInstanceOf(CreateTableStatement::class, $statement);
        $foreignKey = $statement->getForeignKeys()[0];

        self::assertSame(['a', 's', 'count', 'b'], $foreignKey->getColumnNames());
        self::assertSame(
            [['a', null, SortDirection::Desc], ['s', '10', null], ['count', '3', SortDirection::Asc], ['b', null, null]],
            array_map(static fn (ForeignKeyColumn $column): array => [$column->name, $column->length, $column->direction], $foreignKey->columns),
        );
        self::assertSame(
            ['a desc', 's(10)', '`count`(3) ASC', 'b'],
            array_map(static fn (ForeignKeyColumn $column): string => $column->getSql(), $statement->find(ForeignKeyColumn::class)),
        );
        self::assertSame(
            "CREATE TABLE t (\n    a INT,\n    s TEXT,\n    FOREIGN KEY (a DESC, s(10), `count`(3) ASC, b) REFERENCES u (a, s, c, b)\n)",
            (new SqlPrinter())->print($statement),
        );
    }

}
