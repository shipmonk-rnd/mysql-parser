<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `REFERENCES table (columns) [MATCH ...] [ON DELETE ...] [ON UPDATE ...]`
 *
 * @api
 */
final class ReferenceDefinition extends Node
{

    /**
     * @param list<string> $columns
     */
    public function __construct(
        public readonly TableName $table,
        public readonly array $columns,
        public readonly ?ReferenceMatch $match,
        public readonly ?ReferenceAction $onDelete,
        public readonly ?ReferenceAction $onUpdate,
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
