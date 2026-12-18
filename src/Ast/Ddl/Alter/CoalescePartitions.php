<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `COALESCE PARTITION [NO_WRITE_TO_BINLOG] n`
 *
 * @api
 */
final class CoalescePartitions extends PartitionAction
{

    /**
     * @param string $count           number of partitions to remove, as written
     * @param bool   $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     */
    public function __construct(
        public readonly string $count,
        public readonly bool $noWriteToBinlog,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
