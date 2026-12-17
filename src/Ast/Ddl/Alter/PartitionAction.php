<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * Action that manages the partitions of the table
 *
 * @api
 */
abstract class PartitionAction extends AlterAction
{

    final public function isStandalone(): bool
    {
        return true;
    }

}
