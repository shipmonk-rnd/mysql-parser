<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `REORGANIZE PARTITION [NO_WRITE_TO_BINLOG]` without partition names and INTO.
 * The server accepts it for a table with HASH or KEY partitioning only.
 *
 * @api
 */
final class ReorganizePartitionsWithoutInto extends PartitionAction
{

    /**
     * @param bool $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     */
    public function __construct(
        public readonly bool $noWriteToBinlog,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
