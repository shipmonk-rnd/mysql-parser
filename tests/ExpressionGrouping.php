<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests;

use ShipMonk\MySqlParser\Ast\Expression\BetweenOperation;
use ShipMonk\MySqlParser\Ast\Expression\BinaryOperation;
use ShipMonk\MySqlParser\Ast\Expression\CollateExpression;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\InOperation;
use ShipMonk\MySqlParser\Ast\Expression\IntervalExpression;
use ShipMonk\MySqlParser\Ast\Expression\IsOperation;
use ShipMonk\MySqlParser\Ast\Expression\LikeOperation;
use ShipMonk\MySqlParser\Ast\Expression\Parenthesized;
use ShipMonk\MySqlParser\Ast\Expression\PlainFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\RegexpOperation;
use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Expression\UnaryOperation;
use function array_map;
use function implode;

/**
 * Writes an expression with parentheses around each operation. The result is valid SQL with the value of the expression,
 * thus the server can check the tree. Parentheses of the source stay.
 */
final class ExpressionGrouping
{

    public static function group(Expression $expression): string
    {
        return match (true) {
            $expression instanceof Parenthesized => '(' . self::group($expression->expression) . ')',
            $expression instanceof BinaryOperation => '(' . self::group($expression->left) . " {$expression->operator->value} " . self::group($expression->right) . ')',
            $expression instanceof UnaryOperation => "({$expression->operator->value} " . self::group($expression->operand) . ')',
            $expression instanceof BetweenOperation => '(' . self::group($expression->operand) . self::not($expression->not) . ' BETWEEN ' . self::group($expression->low) . ' AND ' . self::group($expression->high) . ')',
            $expression instanceof InOperation => '(' . self::group($expression->operand) . self::not($expression->not) . ' IN ' . ($expression->items instanceof Subquery ? $expression->items->getSql() : '(' . self::groupList($expression->items) . ')') . ')',
            $expression instanceof LikeOperation => '(' . self::group($expression->operand) . self::not($expression->not) . ' LIKE ' . self::group($expression->pattern) . ($expression->escape === null ? '' : ' ESCAPE ' . self::group($expression->escape)) . ')',
            $expression instanceof RegexpOperation => '(' . self::group($expression->operand) . self::not($expression->not) . ' REGEXP ' . self::group($expression->pattern) . ')',
            $expression instanceof IsOperation => '(' . self::group($expression->operand) . ' IS' . self::not($expression->not) . " {$expression->value->value})",
            $expression instanceof CollateExpression => '(' . self::group($expression->expression) . " COLLATE {$expression->collation})",
            $expression instanceof IntervalExpression => 'INTERVAL ' . self::group($expression->value) . " {$expression->unit->value}",
            $expression instanceof PlainFunctionCall => ($expression->isKeywordCall ? $expression->writtenName : "`{$expression->writtenName}`") . '(' . self::groupList($expression->arguments) . ')',
            default => $expression->getSql(),
        };
    }

    /**
     * @param list<Expression> $expressions
     */
    private static function groupList(array $expressions): string
    {
        return implode(', ', array_map(self::group(...), $expressions));
    }

    private static function not(bool $not): string
    {
        return $not ? ' NOT' : '';
    }

}
