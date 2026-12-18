<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `RENAME [TO | AS | =] new_name`
 *
 * @api
 */
final class RenameTable extends AlterAction
{

    public function __construct(
        public readonly TableName $newName,
    )
    {
    }

    /**
     * @return list<TableName>
     */
    public function getChildren(): array
    {
        return [$this->newName];
    }

}
