<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `FOR {UPDATE | SHARE} [OF table, ...] [NOWAIT | SKIP LOCKED]` or `LOCK IN SHARE MODE`
 *
 * @api
 */
final class LockingClause extends Node
{

    /**
     * @param list<TableName>       $tables     tables or aliases after OF; empty when the clause locks all tables. `t.*` gives the same name as `t`.
     * @param LockedRowsAction|null $lockedRows null when the query waits for the rows that another transaction locked
     */
    public function __construct(
        public readonly LockStrength $strength,
        public readonly array $tables,
        public readonly ?LockedRowsAction $lockedRows,
    )
    {
    }

    /**
     * @return list<TableName>
     */
    public function getChildren(): array
    {
        return $this->tables;
    }

}
