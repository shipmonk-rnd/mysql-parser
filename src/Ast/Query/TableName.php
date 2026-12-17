<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * `table [PARTITION (...)] [[AS] alias] [index hints]`
 *
 * @api
 */
final class TableName extends TableReference
{

    /**
     * @param list<string>    $partitions
     * @param list<IndexHint> $indexHints
     */
    public function __construct(
        public readonly QualifiedName $name,
        public readonly ?string $alias,
        public readonly array $partitions,
        public readonly array $indexHints,
    )
    {
    }

    /**
     * @return list<QualifiedName|IndexHint>
     */
    public function getChildren(): array
    {
        return [$this->name, ...$this->indexHints];
    }

}
