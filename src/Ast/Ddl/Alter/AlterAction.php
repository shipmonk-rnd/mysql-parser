<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * One item of the ALTER TABLE action list.
 * The source text of an action is usually the whole action. The list form `ADD [COLUMN] (column_definition, index, ...)`
 * gives one action for each item, and the source text of such an action is the item, without ADD.
 *
 * @api
 */
abstract class AlterAction extends Node
{

    /**
     * The server accepts a standalone action only without other actions.
     * ALGORITHM, LOCK and VALIDATION must be before it, and ORDER BY and `PARTITION BY` cannot be after it.
     * These are the actions of partitions, `DISCARD TABLESPACE`, `IMPORT TABLESPACE`, `SECONDARY_LOAD` and `SECONDARY_UNLOAD`.
     * The table option `TABLESPACE = name` is not standalone.
     */
    public function isStandalone(): bool
    {
        return false;
    }

}
