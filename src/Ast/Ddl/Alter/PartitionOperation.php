<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Statement\TableMaintenanceOption;

/**
 * Operation on existing partitions, e.g. `TRUNCATE PARTITION p0, p1` or `CHECK PARTITION ALL QUICK`
 *
 * @api
 */
final class PartitionOperation extends PartitionAction
{

    /**
     * @param non-empty-list<string>|null  $partitions      null for ALL
     * @param bool                         $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     * @param list<TableMaintenanceOption> $options         options of CHECK and REPAIR
     */
    public function __construct(
        public readonly PartitionOperationKind $kind,
        public readonly ?array $partitions,
        public readonly bool $noWriteToBinlog,
        public readonly array $options,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
