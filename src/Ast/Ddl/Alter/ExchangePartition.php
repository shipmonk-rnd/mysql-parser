<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `EXCHANGE PARTITION name WITH TABLE table [{WITH | WITHOUT} VALIDATION]`
 *
 * @api
 */
final class ExchangePartition extends PartitionAction
{

    /**
     * @param bool|null $validation true for WITH VALIDATION, false for WITHOUT VALIDATION, null when not given
     */
    public function __construct(
        public readonly string $partition,
        public readonly TableName $table,
        public readonly ?bool $validation,
    )
    {
    }

    /**
     * @return list<TableName>
     */
    public function getChildren(): array
    {
        return [$this->table];
    }

}
