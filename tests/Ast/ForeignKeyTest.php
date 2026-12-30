<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\KeyColumn;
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
            array_map(static fn (KeyColumn $column): array => [$column->name, $column->prefixLength, $column->direction], $foreignKey->columns),
        );
        self::assertSame(
            ['a desc', 's(10)', '`count`(3) ASC', 'b'],
            array_map(static fn (KeyColumn $column): string => $column->getSql(), $statement->find(KeyColumn::class)),
        );
        self::assertSame(
            "CREATE TABLE t (\n    a INT,\n    s TEXT,\n    FOREIGN KEY (a DESC, s(10), `count`(3) ASC, b) REFERENCES u (a, s, c, b)\n)",
            (new SqlPrinter())->print($statement),
        );
    }

    /**
     * The server reads these clauses and gives no error, but they have no effect on the table. Thus the server suite does not see them.
     */
    public function testPrintsClausesWithoutEffect(): void
    {
        $sql = "CREATE TABLE t (\n    a INT REFERENCES u (id) MATCH SIMPLE,\n    FOREIGN KEY (a) REFERENCES u (id) MATCH FULL ON UPDATE CASCADE\n)";

        self::assertSame($sql, (new SqlPrinter())->print(TestParser::create()->parseSingleStatement($sql)));
    }

    public function testNamesAndRanges(): void
    {
        $statement = TestParser::create()->parseSingleStatement('CREATE TABLE t (a INT, CONSTRAINT c FOREIGN KEY ix (a(0) DESC) REFERENCES u (id) ON DELETE CASCADE)');
        self::assertInstanceOf(CreateTableStatement::class, $statement);
        $foreignKey = $statement->getForeignKeys()[0];

        self::assertSame(['c', 'ix'], [$foreignKey->constraintName, $foreignKey->indexName]);
        self::assertSame('0', $foreignKey->columns[0]->prefixLength);
        self::assertSame('CONSTRAINT c FOREIGN KEY ix (a(0) DESC) REFERENCES u (id) ON DELETE CASCADE', $foreignKey->getSql());
        self::assertSame('REFERENCES u (id) ON DELETE CASCADE', $foreignKey->reference->getSql());
        self::assertSame(
            "CREATE TABLE t (\n    a INT,\n    CONSTRAINT c FOREIGN KEY ix (a(0) DESC) REFERENCES u (id) ON DELETE CASCADE\n)",
            (new SqlPrinter())->print($statement),
        );
    }

}
