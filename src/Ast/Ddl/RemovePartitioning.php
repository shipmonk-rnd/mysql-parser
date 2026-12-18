<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `REMOVE PARTITIONING` at the end of ALTER TABLE
 *
 * @api
 */
final class RemovePartitioning extends Node
{

    public function getChildren(): array
    {
        return [];
    }

}
