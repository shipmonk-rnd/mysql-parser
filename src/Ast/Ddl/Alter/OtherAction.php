<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * Action without a class of its own: FORCE, ORDER BY, ENABLE KEYS, DISABLE KEYS, DISCARD TABLESPACE,
 * IMPORT TABLESPACE, SECONDARY_LOAD, SECONDARY_UNLOAD and the partition management actions.
 *
 * @api
 */
final class OtherAction extends AlterAction
{

    /**
     * @param string $name         upper-case leading keywords, e.g. `FORCE`, `ORDER BY`, `ADD PARTITION`, `DROP PARTITION`
     * @param bool   $isStandalone true for the partition and tablespace actions: the server accepts no other action
     *                             in the statement and accepts ALGORITHM, LOCK and VALIDATION only before the action
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $isStandalone = false,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
