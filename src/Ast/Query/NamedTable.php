<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `table [PARTITION (...)] [[AS] alias] [index hints]`.
 * In a SingleTableDeleteStatement, the alias is before PARTITION and index hints are not valid.
 *
 * @api
 */
final class NamedTable extends TableReference
{

    /**
     * @param list<string>    $partitions
     * @param list<IndexHint> $indexHints
     */
    public function __construct(
        public readonly TableName $table,
        public readonly ?string $alias,
        public readonly array $partitions,
        public readonly array $indexHints,
    )
    {
    }

    /**
     * @return list<TableName|IndexHint>
     */
    public function getChildren(): array
    {
        return [$this->table, ...$this->indexHints];
    }

}
