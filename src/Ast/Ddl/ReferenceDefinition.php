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
     * @param string|null  $match    `FULL`, `PARTIAL` or `SIMPLE`
     * @param string|null  $onDelete `RESTRICT`, `CASCADE`, `SET NULL`, `NO ACTION` or `SET DEFAULT`
     * @param string|null  $onUpdate the same values as $onDelete
     */
    public function __construct(
        public readonly QualifiedName $table,
        public readonly array $columns,
        public readonly ?string $match,
        public readonly ?string $onDelete,
        public readonly ?string $onUpdate,
    )
    {
    }

}
