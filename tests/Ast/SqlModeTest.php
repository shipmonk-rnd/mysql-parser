<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\Expression\BetweenOperation;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperator;
use ShipMonk\MySqlParser\Ast\Expression\CollateExpression;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\InOperation;
use ShipMonk\MySqlParser\Ast\Expression\IsOperation;
use ShipMonk\MySqlParser\Ast\Expression\KeywordFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\LikeOperation;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\NamedFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\PlainAggregateFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\SelectItem;
use ShipMonk\MySqlParser\Ast\Query\SelectSpecification;
use ShipMonk\MySqlParser\Ast\Statement\SelectStatement;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

/**
 * Trees that depend on the sql_mode. ServerAgreementTest compares the groupings and the strings with the values that the server gives.
 */
final class SqlModeTest extends TestCase
{

    #[DataProvider('provideGroupings')]
    public function testGrouping(
        string $sqlMode,
        string $expression,
        string $grouping,
        string $defaultGrouping,
    ): void
    {
        self::assertSame($grouping, self::group(self::parseExpression($sqlMode, $expression)));
        self::assertSame($defaultGrouping, self::group(self::parseExpression('', $expression)));
    }

    /**
     * @return iterable<string, array{string, string, string, string}> sql_mode, expression, its grouping and its grouping with the default sql_mode
     */
    public static function provideGroupings(): iterable
    {
        $pipes = 'PIPES_AS_CONCAT';
        yield 'concat' => [$pipes, '1 || 2', '(1 || 2)', '(1 OR 2)'];
        yield 'concat is left-associative' => [$pipes, '1 || 2 || 3', '((1 || 2) || 3)', '((1 OR 2) OR 3)'];
        yield 'concat before ^ on its left' => [$pipes, '2 ^ 1 || 0', '(2 ^ (1 || 0))', '((2 ^ 1) OR 0)'];
        yield 'concat before ^ on its right' => [$pipes, '1 || 2 ^ 1', '((1 || 2) ^ 1)', '(1 OR (2 ^ 1))'];
        yield 'concat before *' => [$pipes, '2 * 1 || 0', '(2 * (1 || 0))', '((2 * 1) OR 0)'];
        yield 'unary minus before concat' => [$pipes, '-1 || -2', '((- 1) || (- 2))', '((- 1) OR (- 2))'];
        yield '! before concat' => [$pipes, '!1 || 2', '((! 1) || 2)', '((! 1) OR 2)'];
        yield 'COLLATE before concat' => [$pipes, "'a' || 'b' COLLATE utf8mb4_bin", "('a' || ('b' COLLATE utf8mb4_bin))", "('a' OR ('b' COLLATE utf8mb4_bin))"];
        yield 'BINARY before concat' => [$pipes, "BINARY 'a' || 'b'", "((BINARY 'a') || 'b')", "((BINARY 'a') OR 'b')"];
        yield 'concat before NOT' => [$pipes, 'NOT 0 || 1', '(NOT (0 || 1))', '((NOT 0) OR 1)'];
        yield 'concat before comparison' => [$pipes, '3 || 4 = 4', '((3 || 4) = 4)', '(3 OR (4 = 4))'];
        yield 'concat in the pattern of LIKE' => [$pipes, "'ab' LIKE 'a' || 'b'", "('ab' LIKE ('a' || 'b'))", "(('ab' LIKE 'a') OR 'b')"];
        yield 'concat before OR' => [$pipes, 'NULL || 1 OR 0', '((NULL || 1) OR 0)', '((NULL OR 1) OR 0)'];

        $not = 'HIGH_NOT_PRECEDENCE';
        yield 'NOT before BETWEEN' => [$not, 'NOT 1 BETWEEN -5 AND 5', '((NOT 1) BETWEEN (- 5) AND 5)', '(NOT (1 BETWEEN (- 5) AND 5))'];
        yield 'NOT before IN' => [$not, 'NOT 2 IN (1, 7)', '((NOT 2) IN (1, 7))', '(NOT (2 IN (1, 7)))'];
        yield 'NOT before =' => [$not, 'NOT 2 = 1', '((NOT 2) = 1)', '(NOT (2 = 1))'];
        yield 'NOT before IS' => [$not, 'NOT 1 IS NULL', '((NOT 1) IS NULL)', '(NOT (1 IS NULL))'];
        yield 'NOT before LIKE' => [$not, 'NOT 2 LIKE 1', '((NOT 2) LIKE 1)', '(NOT (2 LIKE 1))'];
        yield 'NOT before +' => [$not, 'NOT 1 + 1', '((NOT 1) + 1)', '(NOT (1 + 1))'];
        yield 'NOT before ^' => [$not, 'NOT 2 ^ 1', '((NOT 2) ^ 1)', '(NOT (2 ^ 1))'];
        yield 'NOT before NOT' => [$not, 'NOT NOT 5 = 1', '((NOT (NOT 5)) = 1)', '(NOT (NOT (5 = 1)))'];

        yield 'NOT before concat' => ["{$not},{$pipes}", 'NOT 1 || 2', '((NOT 1) || 2)', '((NOT 1) OR 2)'];
    }

    public function testNotIsOperandWithHighNotPrecedence(): void
    {
        self::assertSame('(1 + (NOT 0))', self::group(self::parseExpression('HIGH_NOT_PRECEDENCE', '1 + NOT 0')));
        self::assertSame('(1 = (NOT 0))', self::group(self::parseExpression('HIGH_NOT_PRECEDENCE', '1 = NOT 0')));
        self::assertSame('(- (NOT 0))', self::group(self::parseExpression('HIGH_NOT_PRECEDENCE', '-NOT 0')));
    }

    public function testConcatIsNotLogicalOr(): void
    {
        $concat = self::parseExpression('PIPES_AS_CONCAT', 'a || b');
        self::assertInstanceOf(BinaryOperation::class, $concat);
        self::assertSame(BinaryOperator::Concat, $concat->operator);
        self::assertSame('||', $concat->symbol);
        self::assertSame('a || b', $concat->getSql());

        $or = self::parseExpression('PIPES_AS_CONCAT', 'a OR b');
        self::assertInstanceOf(BinaryOperation::class, $or);
        self::assertSame(BinaryOperator::Or, $or->operator);
    }

    #[DataProvider('provideStrings')]
    public function testString(
        string $sqlMode,
        string $literal,
        string $value,
    ): void
    {
        $expression = self::parseExpression($sqlMode, $literal);

        self::assertInstanceOf(Literal::class, $expression);
        self::assertSame($value, $expression->value);
    }

    /**
     * @return iterable<array{string, string, string}> sql_mode, string literal and its value
     */
    public static function provideStrings(): iterable
    {
        yield ['', "'a\\nb\\%\\'c'", "a\nb\\%'c"];
        yield ['ANSI_QUOTES', "'a\\nb\"c'", "a\nb\"c"];

        $mode = 'NO_BACKSLASH_ESCAPES';
        yield [$mode, "'\\'", '\\'];
        yield [$mode, "'a\\\\b'", 'a\\\\b'];
        yield [$mode, "'a\\nb\\%'", 'a\\nb\\%'];
        yield [$mode, "'it''s\\'", 'it\'s\\'];
        yield [$mode, '"a""b\\"', 'a"b\\'];
        yield [$mode, "\"a''b\"", "a''b"];
        yield [$mode, "N'\\'", '\\'];
        yield [$mode, "_utf8mb4'\\t'", '\\t'];
        yield [$mode, "'\\' '\\'", '\\\\'];
    }

    public function testQuotedNamesWithNoBackslashEscapes(): void
    {
        $variable = self::parseExpression('NO_BACKSLASH_ESCAPES', "@'x\\y\\'");
        self::assertInstanceOf(UserVariable::class, $variable);
        self::assertSame('x\\y\\', $variable->name);

        $like = self::parseExpression('NO_BACKSLASH_ESCAPES', "a LIKE 'x\\%' ESCAPE '\\'");
        self::assertInstanceOf(LikeOperation::class, $like);
        self::assertInstanceOf(Literal::class, $like->pattern);
        self::assertSame('x\\%', $like->pattern->value);
        self::assertInstanceOf(Literal::class, $like->escape);
        self::assertSame('\\', $like->escape->value);

        [$account] = self::createParser('NO_BACKSLASH_ESCAPES')->parseSingleStatement("DROP USER 'u\\'@'h\\n'")->find(AccountName::class);
        self::assertSame('u\\', $account->user);
        self::assertSame('h\\n', $account->host);
    }

    public function testDoubleQuotedNamesWithAnsiQuotes(): void
    {
        $column = self::parseExpression('ANSI_QUOTES', '"t"."a""b`\\"');
        self::assertInstanceOf(Identifier::class, $column);
        self::assertSame(['t', 'a"b`\\'], $column->parts);

        $backticks = self::parseExpression('ANSI_QUOTES', '`a"b``""`');
        self::assertInstanceOf(Identifier::class, $backticks);
        self::assertSame(['a"b`""'], $backticks->parts);

        $item = self::parseItem('ANSI_QUOTES', '\'a\' "b"');
        self::assertInstanceOf(Literal::class, $item->expression);
        self::assertSame('a', $item->expression->value);
        self::assertSame('b', $item->alias);

        $variable = self::parseExpression('ANSI_QUOTES', '@"x""y"');
        self::assertInstanceOf(UserVariable::class, $variable);
        self::assertSame('x"y', $variable->name);

        $call = self::parseExpression('ANSI_QUOTES', '"count"(a)');
        self::assertInstanceOf(NamedFunctionCall::class, $call);
        self::assertSame('count', $call->writtenName);

        [$account] = self::createParser('ANSI_QUOTES')->parseSingleStatement('DROP USER "u"@"h"')->find(AccountName::class);
        self::assertSame('u', $account->user);
        self::assertSame('h', $account->host);
    }

    public function testSpaceBeforeParenthesisWithIgnoreSpace(): void
    {
        self::assertInstanceOf(NamedFunctionCall::class, self::parseExpression('', 'COUNT (a)'));
        self::assertInstanceOf(PlainAggregateFunctionCall::class, self::parseExpression('IGNORE_SPACE', 'COUNT (a)'));
        foreach ([' ', "\t", "\n", "\r", "\f", "\v", "\r\n", " \t\n"] as $whitespace) {
            self::assertInstanceOf(PlainAggregateFunctionCall::class, self::parseExpression('IGNORE_SPACE', "COUNT{$whitespace}(a)"));
        }
        self::assertInstanceOf(NamedFunctionCall::class, self::parseExpression('', 'NOW ()'));
        self::assertInstanceOf(KeywordFunctionCall::class, self::parseExpression('IGNORE_SPACE', 'NOW ()'));
        self::assertInstanceOf(NamedFunctionCall::class, self::parseExpression('IGNORE_SPACE', 'NOW /* comment */ ()'));
        self::assertInstanceOf(NamedFunctionCall::class, self::parseExpression('IGNORE_SPACE', 'COUNT /* comment */ (a)'));
        self::assertInstanceOf(NamedFunctionCall::class, self::parseExpression('IGNORE_SPACE', 's.COUNT (a)'));
        self::assertInstanceOf(Identifier::class, self::parseExpression('IGNORE_SPACE', 'count'));
    }

    private static function parseExpression(
        string $sqlMode,
        string $sql,
    ): Expression
    {
        return self::parseItem($sqlMode, $sql)->expression;
    }

    private static function parseItem(
        string $sqlMode,
        string $sql,
    ): SelectItem
    {
        $statement = self::createParser($sqlMode)->parseSingleStatement("SELECT {$sql}");
        self::assertInstanceOf(SelectStatement::class, $statement);
        self::assertInstanceOf(SelectSpecification::class, $statement->query->body);
        self::assertCount(1, $statement->query->body->items);

        return $statement->query->body->items[0];
    }

    private static function createParser(string $sqlMode): MySqlParser
    {
        return TestParser::create($sqlMode);
    }

    /**
     * Writes an expression with parentheses around each operation
     */
    private static function group(Expression $expression): string
    {
        $children = array_map(
            static fn (Node $child): string => $child instanceof Expression ? self::group($child) : $child->getSql(),
            $expression->getChildren(),
        );

        return match (true) {
            $expression instanceof BinaryOperation => "({$children[0]} {$expression->operator->value} {$children[1]})",
            $expression instanceof UnaryOperation => "({$expression->operator->value} {$children[0]})",
            $expression instanceof LikeOperation => "({$children[0]} LIKE {$children[1]})",
            $expression instanceof BetweenOperation => "({$children[0]} BETWEEN {$children[1]} AND {$children[2]})",
            $expression instanceof InOperation => "({$children[0]} IN ({$children[1]}, {$children[2]}))",
            $expression instanceof IsOperation => "({$children[0]} IS {$expression->value->value})",
            $expression instanceof CollateExpression => "({$children[0]} COLLATE {$expression->collation})",
            default => $expression->getSql(),
        };
    }

}
