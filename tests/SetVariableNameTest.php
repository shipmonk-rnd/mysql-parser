<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\VariableAssignment;

/**
 * Words that start a form of SET are also names of variables.
 */
final class SetVariableNameTest extends TestCase
{

    #[DataProvider('provideAssignments')]
    public function testKeywordIsVariableName(
        string $sql,
        string $name,
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement($sql);
        $target = $statement->find(VariableAssignment::class)[0]->target;

        self::assertSame(StatementKind::SetVariable, $statement->kind);
        self::assertTrue($target instanceof Identifier || $target instanceof SystemVariable);
        self::assertSame($name, $target->getSql());
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideAssignments(): iterable
    {
        yield ['SET transaction = 1', 'transaction'];
        yield ['SET role := 1', 'role'];
        yield ['SET charset = 1', 'charset'];
        yield ['SET names . a = 1', 'names . a'];
        yield ['SET password . a = 1', 'password . a'];
        yield ['SET GLOBAL transaction = 1', 'GLOBAL transaction'];
        yield ['SET GLOBAL names = 1', 'GLOBAL names'];
    }

    #[DataProvider('provideOtherForms')]
    public function testKeywordStartsOtherForm(
        string $sql,
        StatementKind $kind,
    ): void
    {
        self::assertSame($kind, TestParser::create()->parseSingleStatement($sql)->kind);
    }

    /**
     * @return iterable<array{string, StatementKind}>
     */
    public static function provideOtherForms(): iterable
    {
        yield ['SET TRANSACTION READ ONLY', StatementKind::SetTransaction];
        yield ['SET SESSION TRANSACTION READ ONLY', StatementKind::SetTransaction];
        yield ['SET ROLE a', StatementKind::SetRole];
        yield ['SET CHARSET latin1', StatementKind::SetCharacterSet];
        yield ['SET NAMES latin1', StatementKind::SetNames];
        yield ["SET PASSWORD = 'a'", StatementKind::SetPassword];
    }

}
