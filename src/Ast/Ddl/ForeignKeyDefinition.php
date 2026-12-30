<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use function array_map;

/**
 * @api
 */
final class ForeignKeyDefinition extends TableElement
{

    /**
     * @param string|null                      $constraintName name after CONSTRAINT
     * @param string|null                      $indexName      name after FOREIGN KEY
     * @param non-empty-list<ForeignKeyColumn> $columns
     */
    public function __construct(
        public readonly ?string $constraintName,
        public readonly ?string $indexName,
        public readonly array $columns,
        public readonly ReferenceDefinition $reference,
    )
    {
    }

    /**
     * @return list<ForeignKeyColumn|ReferenceDefinition>
     */
    public function getChildren(): array
    {
        return [...$this->columns, $this->reference];
    }

    /**
     * @return non-empty-list<string>
     */
    public function getColumnNames(): array
    {
        return array_map(static fn (ForeignKeyColumn $column): string => $column->name, $this->columns);
    }

}
