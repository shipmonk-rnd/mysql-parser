<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\DefaultKeyword;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Statement\ConditionInformationAssignment;
use ShipMonk\MySqlParser\Ast\Statement\SignalAssignment;
use ShipMonk\MySqlParser\Ast\Statement\VariableAssignment;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;
use function implode;

final class VariableTest extends TestCase
{

    #[DataProvider('provideAssignments')]
    public function testSetAssignments(
        string $sql,
        string $expected,
    ): void
    {
        $assignments = TestParser::create()->parseSingleStatement($sql)->find(VariableAssignment::class);

        self::assertSame($expected, implode(', ', array_map(
            static fn (VariableAssignment $assignment): string => self::describe($assignment->target) . ' = ' . self::describe($assignment->value),
            $assignments,
        )));
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideAssignments(): iterable
    {
        yield ['SET a = DEFAULT, b = c', 'a = DEFAULT, b = c'];
        yield ['SET a = b, c = DEFAULT', 'a = b, c = DEFAULT'];
        yield ['SET x = ON, y = ALL, z = OFF, w = SYSTEM', "x = 'ON', y = 'ALL', z = OFF, w = 'SYSTEM'"];
        yield ['SET x = BINARY y, z = ROW(1, 2) = ROW(1, 2)', 'x = BINARY y, z = ROW(1, 2) = ROW(1, 2)'];
        yield [
            'SET GLOBAL a = 1, @u = 2, b = 3, @@session.c = 4, d = 5, LOCAL e = 6, f = 7',
            '@@GLOBAL.a = 1, @u = 2, @@GLOBAL.b = 3, @@SESSION.c = 4, @@GLOBAL.d = 5, @@SESSION.e = 6, @@SESSION.f = 7',
        ];
        yield ['SET @@global.a = 1, b = 2', '@@GLOBAL.a = 1, b = 2'];
        yield ['SET GLOBAL a = 1, @@b = 2', '@@GLOBAL.a = 1, @@b = 2'];
        yield ['SET PERSIST_ONLY a = 1, b = 2', '@@PERSIST_ONLY.a = 1, @@PERSIST_ONLY.b = 2'];
        yield ['SET @@persist.a = 1, @@Persist_Only.B = 2', '@@PERSIST.a = 1, @@PERSIST_ONLY.b = 2'];
        yield ['SET GLOBAL Hot.Key_Buffer_Size = 1, @@Global . hot . key_buffer_size = 2', '@@GLOBAL.hot.key_buffer_size = 1, @@GLOBAL.hot.key_buffer_size = 2'];
        yield ['SET NEW.a = 1, x = @y', 'NEW.a = 1, x = @y'];
        yield ['SET NAMES utf8mb4, @a = 1', '@a = 1'];
    }

    public function testScopeInExpression(): void
    {
        $variables = TestParser::create()->parseSingleStatement('SELECT @@persist.x, @@LOCAL.y, @@z, @@`a b`, @@hot . key_buffer_size')->find(SystemVariable::class);

        self::assertSame(['@@persist.x', '@@SESSION.y', '@@z', '@@a b', '@@hot.key_buffer_size'], array_map(self::describe(...), $variables));
    }

    public function testNameDirectlyAfterAt(): void
    {
        // the server reads only the characters directly after `@` as the name: `@ a` is the variable `@` with the alias `a`
        $statement = TestParser::create()->parseSingleStatement("SELECT @ a, @ 'b', @a. c, @1.5, @.a, @ FROM t");

        self::assertSame(
            ['@', '@', '@a.', '@1.5', '@.a', '@'],
            array_map(static fn (UserVariable $variable): string => $variable->getSql(), $statement->find(UserVariable::class)),
        );
        self::assertSame(['', '', 'a.', '1.5', '.a', ''], array_map(static fn (UserVariable $variable): string => $variable->name, $statement->find(UserVariable::class)));
    }

    public function testNameAfterScopeOfSystemVariable(): void
    {
        $variables = TestParser::create()->parseSingleStatement("SELECT @@global.'a', @@session.\"b\".c, @@persist, @@global.local, @@a.local")->find(SystemVariable::class);

        self::assertSame(['@@GLOBAL.a', '@@SESSION.b.c', '@@persist', '@@GLOBAL.local', '@@a.local'], array_map(self::describe(...), $variables));
    }

    public function testUserVariableNameIsDecoded(): void
    {
        $variables = TestParser::create()->parseSingleStatement("SET @'x\\'y' = 1, @\"a\"\"b\" = 2, @`c``d` = 3")->find(UserVariable::class);

        self::assertSame(["x'y", 'a"b', 'c`d'], array_map(static fn (UserVariable $variable): string => $variable->name, $variables));
    }

    public function testSignalAndDiagnosticsItems(): void
    {
        $parser = TestParser::create();

        $signal = $parser->parseSingleStatement("SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = @m, MYSQL_ERRNO = 1001, TABLE_NAME = NULL");
        self::assertSame(
            ['MESSAGE_TEXT = @m', 'MYSQL_ERRNO = 1001', 'TABLE_NAME = NULL'],
            array_map(static fn (SignalAssignment $item): string => $item->item->value . ' = ' . self::describe($item->value), $signal->find(SignalAssignment::class)),
        );

        $diagnostics = $parser->parseSingleStatement('GET DIAGNOSTICS CONDITION @n @a = MYSQL_ERRNO, @b = RETURNED_SQLSTATE');
        self::assertSame(
            ['@a = MYSQL_ERRNO', '@b = RETURNED_SQLSTATE'],
            array_map(static fn (ConditionInformationAssignment $assignment): string => self::describe($assignment->target) . ' = ' . $assignment->item->value, $diagnostics->find(ConditionInformationAssignment::class)),
        );
        self::assertCount(3, $diagnostics->find(UserVariable::class));
    }

    private static function describe(Node $node): string
    {
        return match (true) {
            $node instanceof SystemVariable => '@@' . ($node->scope === null ? '' : $node->scope->value . '.') . $node->name,
            $node instanceof UserVariable => '@' . $node->name,
            $node instanceof DefaultKeyword => 'DEFAULT',
            // a keyword value like ON is a string literal without quotes in the source text
            $node instanceof Literal && $node->type === LiteralType::String && $node->getSql() === $node->value => "'{$node->value}'",
            $node instanceof Identifier => implode('.', $node->parts),
            default => $node->getSql(),
        };
    }

}
