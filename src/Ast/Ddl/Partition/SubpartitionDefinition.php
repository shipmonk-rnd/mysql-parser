<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Partition;

use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `SUBPARTITION name [options]`
 *
 * @api
 */
final class SubpartitionDefinition extends Node
{

    /**
     * @param list<TableOption> $options the same options as in PartitionDefinition
     */
    public function __construct(
        public readonly string $name,
        public readonly array $options,
    )
    {
    }

    /**
     * @return list<TableOption>
     */
    public function getChildren(): array
    {
        return $this->options;
    }

}
