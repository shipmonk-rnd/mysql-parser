<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `PARTITION BY ...` with its partition definitions. Read it with getSql().
 *
 * @api
 */
final class PartitioningClause extends Node
{

    public function getChildren(): array
    {
        return [];
    }

}
