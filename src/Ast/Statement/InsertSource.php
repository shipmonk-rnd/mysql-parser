<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * What INSERT and REPLACE write: InsertValues, InsertAssignments or InsertQuery
 *
 * @api
 */
abstract class InsertSource extends Node
{

    /**
     * Columns of the target table that the statement names. Each row gives their values in the same order.
     *
     * @return list<Identifier> empty when the statement names no column: a row then has a value for each visible column of the table, or no value at all
     */
    abstract public function getTargetColumns(): array;

}
