<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * `old_name TO new_name` of a RenameTableStatement
 *
 * @api
 */
final class TableRename extends Node
{

    public function __construct(
        public readonly QualifiedName $oldName,
        public readonly QualifiedName $newName,
    )
    {
    }

    /**
     * @return list<QualifiedName>
     */
    public function getChildren(): array
    {
        return [$this->oldName, $this->newName];
    }

}
