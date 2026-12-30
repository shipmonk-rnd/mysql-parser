<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParserTests\TestParser;

final class ColumnDefinitionTest extends TestCase
{

    #[DataProvider('provideUnsignedTypes')]
    public function testIsUnsigned(
        string $type,
        bool $isUnsigned,
    ): void
    {
        self::assertSame($isUnsigned, self::parseColumn("a {$type}")->type->isUnsigned());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideUnsignedTypes(): iterable
    {
        foreach (['INT UNSIGNED', 'INT ZEROFILL', 'DECIMAL(5, 2) ZEROFILL', 'INT SIGNED UNSIGNED', 'INT UNSIGNED SIGNED', 'SERIAL'] as $type) {
            yield $type => [$type, true];
        }
        foreach (['INT', 'INT SIGNED', 'BOOL', 'VARCHAR(5)', 'INT SERIAL DEFAULT VALUE'] as $type) {
            yield $type => [$type, false];
        }
    }

    private static function parseColumn(string $definition): ColumnDefinition
    {
        $statement = TestParser::create()->parseSingleStatement("CREATE TABLE t ({$definition})");
        self::assertInstanceOf(CreateTableStatement::class, $statement);

        return $statement->getColumns()[0];
    }

}
