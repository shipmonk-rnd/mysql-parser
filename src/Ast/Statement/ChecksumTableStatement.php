<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `CHECKSUM TABLE table, ... [QUICK | EXTENDED]`
 *
 * @api
 */
final class ChecksumTableStatement extends TableMaintenanceStatement
{

    /**
     * @param non-empty-list<TableName> $tables
     * @param ChecksumMethod|null       $method null when not given
     */
    public function __construct(
        array $tables,
        public readonly ?ChecksumMethod $method,
    )
    {
        parent::__construct(StatementKind::ChecksumTable, $tables);
    }

}
