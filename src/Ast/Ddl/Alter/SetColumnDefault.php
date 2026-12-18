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
     * @param Expression $value literal, or Parenthesized for `SET DEFAULT (expression)`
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
