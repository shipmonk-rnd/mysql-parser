<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\TableOption;

/**
 * Table option in the action list, e.g. `ENGINE = InnoDB` or `DEFAULT CHARACTER SET = utf8mb4`.
 * The list form without commas, `ENGINE = InnoDB COMMENT = '...'`, gives one action for each option.
 *
 * @api
 */
final class SetTableOption extends AlterAction
{

    public function __construct(
        public readonly TableOption $option,
    )
    {
    }

    /**
     * @return list<TableOption>
     */
    public function getChildren(): array
    {
        return [$this->option];
    }

}
