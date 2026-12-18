<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `DROP PARTITION name, ...`
 *
 * @api
 */
final class DropPartitions extends PartitionAction
{

    /**
     * @param non-empty-list<string> $partitions
     */
    public function __construct(
        public readonly array $partitions,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
