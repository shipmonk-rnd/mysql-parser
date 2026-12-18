<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionDefinition;

/**
 * `ADD PARTITION [NO_WRITE_TO_BINLOG] [(definitions)]`. The form `ADD PARTITION PARTITIONS n` is AddPartitionsByCount.
 *
 * @api
 */
final class AddPartitions extends PartitionAction
{

    /**
     * @param list<PartitionDefinition> $definitions     empty for a bare `ADD PARTITION`: the server reads it, but rejects it for each table
     * @param bool                      $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     */
    public function __construct(
        public readonly array $definitions,
        public readonly bool $noWriteToBinlog,
    )
    {
    }

    /**
     * @return list<PartitionDefinition>
     */
    public function getChildren(): array
    {
        return $this->definitions;
    }

}
