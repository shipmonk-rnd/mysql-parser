<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `REPAIR [NO_WRITE_TO_BINLOG | LOCAL] TABLE table, ... [option ...]`
 *
 * @api
 */
final class RepairTableStatement extends TableMaintenanceStatement
{

    /**
     * @param non-empty-list<TableName>    $tables
     * @param bool                         $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     * @param list<TableMaintenanceOption> $options         in the source order: QUICK, EXTENDED or USE_FRM
     */
    public function __construct(
        array $tables,
        public readonly bool $noWriteToBinlog,
        public readonly array $options,
    )
    {
        parent::__construct(StatementKind::RepairTable, $tables);
    }

}
