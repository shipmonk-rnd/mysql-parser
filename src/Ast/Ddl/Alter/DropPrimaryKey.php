<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `DROP PRIMARY KEY`
 *
 * @api
 */
final class DropPrimaryKey extends AlterAction
{

    public function getChildren(): array
    {
        return [];
    }

}
