<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * @api
 */
final class IntoClause extends Node
{

    public function __construct(
        public readonly IntoTarget $target,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
