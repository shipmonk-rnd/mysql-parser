<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `name [(columns)] AS (query)`
 *
 * @api
 */
final class CommonTableExpression extends Node
{

    /**
     * @param list<string> $columns
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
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
