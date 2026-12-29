<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\TableName;
use function array_filter;
use function array_values;

/**
 * `CREATE TABLE` in all its forms except the LIKE form, which is CreateTableLikeStatement.
 * The syntax permits a statement with neither definitions nor a query. The server rejects it when it creates the table.
 *
 * @api
 */
final class CreateTableStatement extends TableCreationStatement
{

    /**
     * @param list<TableElement> $elements columns, indexes and constraints; empty when the statement has no definition list
     * @param list<TableOption>  $options
     */
    public function __construct(
        TableName $table,
        bool $temporary,
        bool $ifNotExists,
        public readonly array $elements,
        public readonly array $options,
        public readonly ?PartitioningClause $partitioning,
        public readonly ?CreateTableAsQuery $asQuery,
    )
    {
        parent::__construct($table, $temporary, $ifNotExists);
    }

    public function getChildren(): array
    {
        return self::collect($this->table, $this->elements, $this->options, $this->partitioning, $this->asQuery);
    }

    /**
     * @return list<ColumnDefinition>
     */
    public function getColumns(): array
    {
        return array_values(array_filter($this->elements, static fn (TableElement $element): bool => $element instanceof ColumnDefinition));
    }

    /**
     * @return list<ForeignKeyDefinition>
     */
    public function getForeignKeys(): array
    {
        return array_values(array_filter($this->elements, static fn (TableElement $element): bool => $element instanceof ForeignKeyDefinition));
    }

    /**
     * Returns the last option with the name: the server uses the last of repeated options.
     */
    public function getOption(string $name): ?TableOption
    {
        $result = null;
        foreach ($this->options as $option) {
            if ($option->name === $name) {
                $result = $option;
            }
        }

        return $result;
    }

}
