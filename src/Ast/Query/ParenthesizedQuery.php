<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * @api
 */
final class ParenthesizedQuery extends QueryBody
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
