<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * One item of the ALTER TABLE action list
 *
 * @api
 */
abstract class AlterAction extends Node
{

    /**
     * The server accepts a standalone action only without other actions and table options.
     * ALGORITHM, LOCK and VALIDATION must be before it. These are the partition and tablespace actions.
     */
    public function isStandalone(): bool
    {
        return false;
    }

}
