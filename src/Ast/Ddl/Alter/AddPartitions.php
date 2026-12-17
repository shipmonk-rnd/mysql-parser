<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionDefinition;

/**
 * `ADD PARTITION [NO_WRITE_TO_BINLOG] {(definitions) | PARTITIONS n}`
 *
 * @api
 */
final class AddPartitions extends PartitionAction
{

    /**
     * @param list<PartitionDefinition> $definitions
     * @param string|null               $partitionCount  number after PARTITIONS, as written
     * @param bool                      $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     */
    public function __construct(
        public readonly array $definitions,
        public readonly ?string $partitionCount,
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
