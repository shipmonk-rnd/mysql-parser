<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Node;

/**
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
        public readonly Subquery $query,
    )
    {
    }

    /**
     * @return list<Subquery>
     */
    public function getChildren(): array
    {
        return [$this->query];
    }

}
