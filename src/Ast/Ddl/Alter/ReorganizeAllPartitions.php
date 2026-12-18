<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `REORGANIZE PARTITION [NO_WRITE_TO_BINLOG]` without partition names and INTO
 *
 * @api
 */
final class ReorganizeAllPartitions extends PartitionAction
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
