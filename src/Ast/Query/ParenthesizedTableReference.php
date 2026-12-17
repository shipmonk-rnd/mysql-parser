<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * `(table_reference)` or `(table_reference, table_reference, ...)`
 *
 * @api
 */
final class ParenthesizedTableReference extends TableReference
{

    /**
     * @param non-empty-list<TableReference> $references
     */
    public function __construct(
        public readonly array $references,
    )
    {
    }

    /**
     * @return list<TableReference>
     */
    public function getChildren(): array
    {
        return $this->references;
    }

}
