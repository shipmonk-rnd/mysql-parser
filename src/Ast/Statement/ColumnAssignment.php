<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `column = value` in UPDATE, INSERT ... SET and ON DUPLICATE KEY UPDATE
 *
 * @api
 */
final class ColumnAssignment extends Node
{

    public function __construct(
        public readonly Identifier $column,
        public readonly Expression $value,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->column, $this->value];
    }

}
