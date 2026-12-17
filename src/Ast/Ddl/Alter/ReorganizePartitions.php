<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\Partition\PartitionDefinition;

/**
 * `REORGANIZE PARTITION [NO_WRITE_TO_BINLOG] [name, ... INTO (definitions)]`
 *
 * @api
 */
final class ReorganizePartitions extends PartitionAction
{

    /**
     * @param list<string>              $partitions      empty for the form without INTO
     * @param list<PartitionDefinition> $definitions     empty for the form without INTO
     * @param bool                      $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     */
    public function __construct(
        public readonly array $partitions,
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
