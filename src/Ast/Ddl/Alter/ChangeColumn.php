<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;

/**
 * `CHANGE [COLUMN] old_name column_definition [FIRST | AFTER column]`
 *
 * @api
 */
final class ChangeColumn extends AlterAction
{

    public function __construct(
        public readonly string $oldName,
        public readonly ColumnDefinition $column,
        public readonly ?ColumnPosition $position,
    )
    {
    }

    public function getChildren(): array
    {
        return self::collect($this->column, $this->position);
    }

}
