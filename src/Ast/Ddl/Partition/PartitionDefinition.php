<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Partition;

use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `PARTITION name [VALUES ...] [options] [(subpartitions)]`
 *
 * @api
 */
final class PartitionDefinition extends Node
{

    /**
     * @param list<TableOption>            $options       e.g. `ENGINE`, `COMMENT`, `DATA DIRECTORY`, `TABLESPACE`
     * @param list<SubpartitionDefinition> $subpartitions
     */
    public function __construct(
        public readonly string $name,
        public readonly ?PartitionValues $values,
        public readonly array $options,
        public readonly array $subpartitions,
    )
    {
    }

    public function getChildren(): array
    {
        return self::collect($this->values, $this->options, $this->subpartitions);
    }

}
