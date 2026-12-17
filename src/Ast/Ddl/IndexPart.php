<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;

/**
 * @api
 */
final class IndexPart extends Node
{

    /**
     * @param string|null     $column     column name; null for a functional key part
     * @param Expression|null $expression expression of a functional key part, without its parentheses
     */
    public function __construct(
        public readonly ?string $column,
        public readonly ?Expression $expression,
        public readonly ?string $length,
        public readonly ?SortDirection $direction,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->expression === null ? [] : [$this->expression];
    }

}
