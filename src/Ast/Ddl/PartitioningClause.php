<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Ddl\Partition\HashPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\KeyPartitioning;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitioningMethod;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `PARTITION BY method [PARTITIONS n] [SUBPARTITION BY method [SUBPARTITIONS n]] [(definitions)]`
 *
 * @api
 */
final class PartitioningClause extends Node
{

    /**
     * @param string|null               $partitionCount    number after PARTITIONS, as written
     * @param string|null               $subpartitionCount number after SUBPARTITIONS, as written
     * @param list<PartitionDefinition> $definitions
     */
    public function __construct(
        public readonly PartitioningMethod $method,
        public readonly ?string $partitionCount,
        public readonly HashPartitioning|KeyPartitioning|null $subpartitionMethod,
        public readonly ?string $subpartitionCount,
        public readonly array $definitions,
    )
    {
    }

    public function getChildren(): array
    {
        return self::collect($this->method, $this->subpartitionMethod, $this->definitions);
    }

}
