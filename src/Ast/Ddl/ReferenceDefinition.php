<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\QualifiedName;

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
        public readonly QualifiedName $table,
        public readonly array $columns,
        public readonly ?ReferenceMatch $match,
        public readonly ?ReferenceAction $onDelete,
        public readonly ?ReferenceAction $onUpdate,
    )
    {
    }

    /**
     * @return list<QualifiedName>
     */
    public function getChildren(): array
    {
        return [$this->table];
    }

}
