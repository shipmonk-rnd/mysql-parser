<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `RENAME COLUMN old_name TO new_name`
 *
 * @api
 */
final class RenameColumn extends AlterAction
{

    public function __construct(
        public readonly string $oldName,
        public readonly string $newName,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
