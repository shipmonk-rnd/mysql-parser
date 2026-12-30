<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `OPTIMIZE [NO_WRITE_TO_BINLOG | LOCAL] TABLE table, ...`
 *
 * @api
 */
final class OptimizeTableStatement extends TableMaintenanceStatement
{

    /**
     * @param non-empty-list<TableName> $tables
     * @param bool                      $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     */
    public function __construct(
        array $tables,
        public readonly bool $noWriteToBinlog,
    )
    {
        parent::__construct(StatementKind::OptimizeTable, $tables);
    }

}
