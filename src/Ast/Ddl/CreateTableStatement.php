<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use function array_filter;
use function array_values;

/**
 * @api
 */
final class CreateTableStatement extends Statement
{

    /**
     * @param list<TableElement>     $elements          columns, indexes and constraints; empty when the statement has no definition list
     * @param list<TableOption>      $options
     * @param QualifiedName|null     $like              table of the `LIKE table` form
     * @param DuplicateHandling|null $duplicateHandling keyword before the query
     * @param QueryExpression|null   $query             query of the `CREATE TABLE ... SELECT` form
     */
    public function __construct(
        public readonly QualifiedName $table,
        public readonly bool $temporary,
        public readonly bool $ifNotExists,
        public readonly array $elements,
        public readonly array $options,
        public readonly ?PartitioningClause $partitioning,
        public readonly ?QualifiedName $like,
        public readonly ?DuplicateHandling $duplicateHandling,
        public readonly ?QueryExpression $query,
    )
    {
        parent::__construct(StatementKind::CreateTable);
    }

    public function getChildren(): array
    {
        return self::collect($this->table, $this->like, $this->elements, $this->options, $this->partitioning, $this->query);
    }

    /**
     * The server does not commit the open transaction for CREATE TEMPORARY TABLE.
     */
    public function isDdl(): bool
    {
        return !$this->temporary && parent::isDdl();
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
