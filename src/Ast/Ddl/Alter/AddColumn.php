<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;

/**
 * `ADD [COLUMN] column_definition [FIRST | AFTER column]`.
 * The list form `ADD [COLUMN] (column_definition, index, ...)` gives one action for each item: AddColumn, AddIndex, AddForeignKey or AddCheck.
 * The source text of such an action is its item, without ADD.
 *
 * @api
 */
final class AddColumn extends AlterAction
{

    public function __construct(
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
