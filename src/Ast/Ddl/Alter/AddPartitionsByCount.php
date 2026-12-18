<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `ADD PARTITION [NO_WRITE_TO_BINLOG] PARTITIONS n` of a table partitioned by HASH or KEY
 *
 * @api
 */
final class AddPartitionsByCount extends PartitionAction
{

    /**
     * @param string $count           number of new partitions, as written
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
