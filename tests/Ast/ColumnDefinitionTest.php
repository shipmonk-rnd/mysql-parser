<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\DataType;
use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\CreateTableStatement;
use ShipMonk\MySqlParser\Printer\SqlPrinter;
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

    #[DataProvider('provideNullability')]
    public function testLastClauseDecidesAboutNull(
        string $clauses,
        ?bool $isNullable,
        string $printedClauses,
    ): void
    {
        $column = self::parseColumn("a INT {$clauses}");

        self::assertSame($isNullable, $column->nullable);
        self::assertSame("a INT {$printedClauses}", (new SqlPrinter())->printColumnDefinition($column));
    }

    /**
     * @return iterable<string, array{string, bool|null, string}>
     */
    public static function provideNullability(): iterable
    {
        yield 'only AUTO_INCREMENT' => ['AUTO_INCREMENT', null, 'AUTO_INCREMENT'];
        yield 'NOT NULL after NULL' => ['NULL NOT NULL', false, 'NOT NULL'];
        yield 'NULL after NOT NULL' => ['NOT NULL NULL', true, 'NULL'];
        yield 'AUTO_INCREMENT after NULL' => ['NULL AUTO_INCREMENT UNIQUE', false, 'NOT NULL AUTO_INCREMENT UNIQUE'];
        yield 'NULL after AUTO_INCREMENT' => ['AUTO_INCREMENT UNIQUE NULL', true, 'AUTO_INCREMENT NULL UNIQUE'];
        yield 'SERIAL DEFAULT VALUE after NULL' => ['NULL SERIAL DEFAULT VALUE', false, 'NOT NULL SERIAL DEFAULT VALUE'];
        yield 'NULL after SERIAL DEFAULT VALUE' => ['SERIAL DEFAULT VALUE NULL', true, 'SERIAL DEFAULT VALUE NULL'];
        yield 'NOT NULL after NULL in a primary key' => ['NULL NOT NULL PRIMARY KEY', true, 'NULL PRIMARY KEY'];
        yield 'AUTO_INCREMENT after NULL in a primary key' => ['KEY NULL AUTO_INCREMENT', true, 'AUTO_INCREMENT NULL PRIMARY KEY'];
    }

    #[DataProvider('provideRepeatedDefaults')]
    public function testLastDefaultWins(
        string $clauses,
        string $expected,
    ): void
    {
        self::assertSame("a INT DEFAULT {$expected}", (new SqlPrinter())->printColumnDefinition(self::parseColumn("a INT {$clauses}")));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideRepeatedDefaults(): iterable
    {
        yield ['DEFAULT 1 DEFAULT 2', '2'];
        yield ['DEFAULT 1 DEFAULT NULL', 'NULL'];
        yield ['DEFAULT NULL DEFAULT 1', '1'];
        yield ['DEFAULT (1) DEFAULT (2)', '(2)'];
        yield ['DEFAULT NULL DEFAULT (1)', '(1)'];
        yield ['DEFAULT (1) DEFAULT NULL', '(1)'];
        yield ['DEFAULT (1) DEFAULT 2 DEFAULT NULL', '(1)'];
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
            nullable: null,
            default: $value,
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
