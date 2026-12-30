<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\VariableScope;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\VariableAssignment;

/**
 * Words that start a form of SET are also names of variables.
 */
final class SetVariableNameTest extends TestCase
{

    /**
     * @param array{null, list<string>}|array{VariableScope, string} $expected scope and name of the variable
     */
    #[DataProvider('provideAssignments')]
    public function testKeywordIsVariableName(
        string $sql,
        array $expected,
    ): void
    {
        $statement = TestParser::create()->parseSingleStatement($sql);
        $target = $statement->find(VariableAssignment::class)[0]->target;

        self::assertSame(StatementKind::SetVariable, $statement->kind);
        self::assertEquals($expected, match (true) {
            $target instanceof Identifier => [null, $target->parts],
            $target instanceof SystemVariable => [$target->scope, $target->name],
            default => null,
        });
    }

    /**
     * @return iterable<array{string, array{null, list<string>}|array{VariableScope, string}}>
     */
    public static function provideAssignments(): iterable
    {
        yield ['SET transaction = 1', [null, ['transaction']]];
        yield ['SET transaction := 1', [null, ['transaction']]];
        yield ['SET role := 1', [null, ['role']]];
        yield ['SET charset = 1', [null, ['charset']]];
        yield ['SET names . a = 1', [null, ['names', 'a']]];
        yield ['SET password . a = 1', [null, ['password', 'a']]];
        yield ['SET GLOBAL transaction = 1', [VariableScope::Global, 'transaction']];
        yield ['SET GLOBAL transaction := 1', [VariableScope::Global, 'transaction']];
        yield ['SET PERSIST transaction = 1', [VariableScope::Persist, 'transaction']];
        yield ['SET PERSIST_ONLY names = 1', [VariableScope::PersistOnly, 'names']];
        yield ['SET SESSION transaction . a = 1', [VariableScope::Session, 'transaction.a']];
        yield ['SET GLOBAL names = 1', [VariableScope::Global, 'names']];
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
