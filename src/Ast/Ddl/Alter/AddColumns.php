<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Ddl\ColumnDefinition;
use ShipMonk\MySqlParser\Ast\Ddl\TableElement;
use function array_filter;
use function array_values;

/**
 * `ADD [COLUMN] (column_definition, ...)`. The list can also hold indexes and constraints.
 *
 * @api
 */
final class AddColumns extends AlterAction
{

    /**
     * @param non-empty-list<TableElement> $elements
     */
    public function __construct(
        public readonly array $elements,
    )
    {
    }

    /**
     * @return list<TableElement>
     */
    public function getChildren(): array
    {
        return $this->elements;
    }

    /**
     * @return list<ColumnDefinition>
     */
    public function getColumns(): array
    {
        return array_values(array_filter($this->elements, static fn (TableElement $element): bool => $element instanceof ColumnDefinition));
    }

}
