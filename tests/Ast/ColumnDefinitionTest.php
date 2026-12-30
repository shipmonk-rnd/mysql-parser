<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnNullability;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;
use function implode;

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

    #[DataProvider('provideNullability')]
    public function testNullability(
        string $definition,
        ?ColumnNullability $nullability,
        bool $isNullable,
        string $printed,
    ): void
    {
        $column = self::parseColumn("a {$definition}");

        self::assertSame($nullability, $column->nullability);
        self::assertSame($isNullable, $column->isNullable());
        self::assertSame("a {$printed}", (new SqlPrinter())->printColumnDefinition($column));
    }

    /**
     * @return iterable<string, array{string, ColumnNullability|null, bool, string}>
     */
    public static function provideNullability(): iterable
    {
        $unchanged = [
            'INT' => [null, true],
            'INT NULL' => [ColumnNullability::Null, true],
            'INT NOT NULL' => [ColumnNullability::NotNull, false],
            'INT NULL NOT NULL' => [ColumnNullability::OverriddenNull, false],
            'INT AUTO_INCREMENT' => [null, false],
            'INT AUTO_INCREMENT NULL' => [ColumnNullability::Null, true],
            'INT NULL AUTO_INCREMENT' => [ColumnNullability::OverriddenNull, false],
            'INT NOT NULL AUTO_INCREMENT' => [ColumnNullability::NotNull, false],
            'INT SERIAL DEFAULT VALUE' => [null, false],
            'INT SERIAL DEFAULT VALUE NULL' => [ColumnNullability::Null, true],
            'INT NULL SERIAL DEFAULT VALUE' => [ColumnNullability::OverriddenNull, false],
            'INT PRIMARY KEY' => [null, false],
            'INT NULL NOT NULL PRIMARY KEY' => [ColumnNullability::OverriddenNull, false],
            'SERIAL' => [null, false],
            'SERIAL NULL' => [ColumnNullability::Null, true],
        ];
        foreach ($unchanged as $definition => [$nullability, $isNullable]) {
            yield $definition => [$definition, $nullability, $isNullable, $definition];
        }

        $changed = [
            'INT NOT NULL NULL' => [ColumnNullability::Null, true, 'INT NULL'],
            'INT NULL NOT NULL NULL' => [ColumnNullability::Null, true, 'INT NULL'],
            'INT NULL NOT NULL NOT NULL' => [ColumnNullability::OverriddenNull, false, 'INT NULL NOT NULL'],
            'INT AUTO_INCREMENT NOT NULL' => [ColumnNullability::NotNull, false, 'INT NOT NULL AUTO_INCREMENT'],
            'INT AUTO_INCREMENT NULL NOT NULL' => [ColumnNullability::OverriddenNull, false, 'INT NULL AUTO_INCREMENT'],
        ];
        foreach ($changed as $definition => [$nullability, $isNullable, $printed]) {
            yield $definition => [$definition, $nullability, $isNullable, $printed];
        }
    }

    /**
     * @param list<string> $overridden
     */
    #[DataProvider('provideRepeatedDefaults')]
    public function testRepeatedDefault(
        string $clauses,
        string $default,
        array $overridden,
    ): void
    {
        $column = self::parseColumn("a INT {$clauses}");
        $printed = (new SqlPrinter())->printColumnDefinition($column);

        self::assertSame($default, $column->default?->getSql());
        self::assertSame($overridden, array_map(static fn (Expression $value): string => $value->getSql(), $column->overriddenDefaults));
        self::assertSame('a INT DEFAULT ' . implode(' DEFAULT ', [...$overridden, $default]), $printed);
        self::assertSame($printed, (new SqlPrinter())->printColumnDefinition(self::parseColumn($printed)));
    }

    /**
     * @return iterable<array{string, string, list<string>}>
     */
    public static function provideRepeatedDefaults(): iterable
    {
        yield ['DEFAULT 1', '1', []];
        yield ['DEFAULT 1 DEFAULT 2', '2', ['1']];
        yield ['DEFAULT 1 DEFAULT NULL', 'NULL', ['1']];
        yield ['DEFAULT NULL DEFAULT 1', '1', ['NULL']];
        yield ['DEFAULT (1) DEFAULT 2', '2', ['(1)']];
        yield ['DEFAULT 2 DEFAULT (1)', '(1)', ['2']];
        yield ['DEFAULT (1) DEFAULT (2)', '(2)', ['(1)']];
        yield ['DEFAULT NULL DEFAULT (1)', '(1)', ['NULL']];
        yield ['DEFAULT (1) DEFAULT NULL', '(1)', ['NULL']];
        yield ['DEFAULT (1) DEFAULT (2) DEFAULT NULL', '(2)', ['(1)', 'NULL']];
        yield ['DEFAULT (1) DEFAULT 2 DEFAULT NULL', '(1)', ['2', 'NULL']];
    }

    public function testFindReturnsPartsOfEachDefault(): void
    {
        self::assertCount(2, self::parseColumn('a INT DEFAULT (?) DEFAULT (?)')->find(Placeholder::class));
    }

    public function testEnumAndSetMembers(): void
    {
        $enum = self::parseColumn("a ENUM('x', X'41', 0x42, b'01000011', 0b01000100)");
        $set = self::parseColumn("a SET(0x43, 'y')");

        self::assertSame(['x', "X'41'", '0x42', "b'01000011'", '0b01000100'], $enum->type->getValueTexts());
        self::assertSame("a ENUM('x', X'41', 0x42, b'01000011', 0b01000100)", (new SqlPrinter())->printColumnDefinition($enum));
        self::assertSame("a SET(0x43, 'y')", (new SqlPrinter())->printColumnDefinition($set));
    }

    /**
     * The grammar has parentheses around each default value that is not a literal or a decimal number with a sign.
     */
    #[DataProvider('provideDefaultValues')]
    public function testDefaultValueFromAnotherStatementGetsParentheses(
        string $expression,
        string $expected,
    ): void
    {
        $value = self::parseColumn("a INT AS ({$expression})")->generated?->expression;
        self::assertNotNull($value);
        $column = new ColumnDefinition(
            name: 'a',
            type: new DataType('INT', [], values: [], attributes: [], charset: null),
            nullability: null,
            default: $value,
            overriddenDefaults: [],
            onUpdate: null,
            autoIncrement: false,
            serialDefaultValue: false,
            primaryKey: false,
            uniqueKey: false,
            comment: null,
            collation: null,
            columnFormat: null,
            storage: null,
            srid: null,
            visible: null,
            notSecondary: false,
            engineAttribute: null,
            secondaryEngineAttribute: null,
            generated: null,
            checks: [],
            reference: null,
        );

        $printed = (new SqlPrinter())->printColumnDefinition($column);

        self::assertSame("a INT DEFAULT {$expected}", $printed);
        self::assertSame($printed, (new SqlPrinter())->printColumnDefinition(self::parseColumn($printed)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDefaultValues(): iterable
    {
        foreach (['1', '-1', '+1.5', '-1e3', "'a'", 'TRUE', 'NULL', '0x1', '(1 + 1)', 'NOW()', 'now(3)', 'CURRENT_TIMESTAMP', 'LOCALTIME', 'LOCALTIMESTAMP(2)'] as $expression) {
            yield $expression => [$expression, $expression];
        }
        foreach (['-TRUE', "-'1'", '-0x1', "-b'1'", '-NULL', '- -1', '!1', '1 + 1', 'UUID()', 's.now()', 'UTC_TIMESTAMP()'] as $expression) {
            yield $expression => [$expression, "({$expression})"];
        }
    }

    private static function parseColumn(string $definition): ColumnDefinition
    {
        $statement = TestParser::create()->parseSingleStatement("CREATE TABLE t ({$definition})");
        self::assertInstanceOf(CreateTableStatement::class, $statement);

        return $statement->getColumns()[0];
    }

}
