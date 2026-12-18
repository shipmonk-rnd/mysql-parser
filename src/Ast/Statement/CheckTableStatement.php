<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * `CHECK TABLE table, ... [option ...]`
 *
 * @api
 */
final class CheckTableStatement extends TableMaintenanceStatement
{

    /**
     * @param non-empty-list<QualifiedName> $tables
     * @param list<TableMaintenanceOption>  $options in the source order: QUICK, FAST, MEDIUM, EXTENDED, CHANGED or FOR UPGRADE
     */
    public function __construct(
        array $tables,
        public readonly array $options,
    )
    {
        parent::__construct($tables);
    }

}
