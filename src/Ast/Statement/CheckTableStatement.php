<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `CHECK TABLE table, ... [option ...]`
 *
 * @api
 */
final class CheckTableStatement extends TableMaintenanceStatement
{

    /**
     * @param non-empty-list<TableName>    $tables
     * @param list<TableMaintenanceOption> $options in the source order: QUICK, FAST, MEDIUM, EXTENDED, CHANGED or FOR UPGRADE
     */
    public function __construct(
        array $tables,
        public readonly array $options,
    )
    {
        parent::__construct(StatementKind::CheckTable, $tables);
    }

}
