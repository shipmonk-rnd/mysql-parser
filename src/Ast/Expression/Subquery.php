<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Query\QueryExpression;

/**
 * Query in parentheses used as an expression
 *
 * @api
 */
final class Subquery extends Expression
{

    public function __construct(
        public readonly QueryExpression $query,
    )
    {
    }

    /**
     * @return list<QueryExpression>
     */
    public function getChildren(): array
    {
        return [$this->query];
    }

}
