<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `ALTER [COLUMN] name SET DEFAULT value`
 *
 * @api
 */
final class SetColumnDefault extends AlterAction
{

    /**
     * @param string     $name  column name
     * @param Expression $value a literal, a number with a sign (UnaryOperation), or Parenthesized for `SET DEFAULT (expression)`.
     *                          SqlPrinter writes another expression in parentheses.
     */
    public function __construct(
        public readonly string $name,
        public readonly Expression $value,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->value];
    }

}
