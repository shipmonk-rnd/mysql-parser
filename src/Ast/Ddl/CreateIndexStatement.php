<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `CREATE [UNIQUE | FULLTEXT | SPATIAL] INDEX name [USING type] ON table (parts) [options]`
 * It has no IndexDefinition, because the table name is between the index name and the parts.
 *
 * @api
 */
final class CreateIndexStatement extends Statement
{

    /**
     * @param IndexKind                 $indexKind every kind except PrimaryKey
     * @param string                    $index     name of the index
     * @param non-empty-list<IndexPart> $parts
     * @param bool|null                 $visible   true for VISIBLE, false for INVISIBLE, null when not given
     */
    public function __construct(
        public readonly IndexKind $indexKind,
        public readonly string $index,
        public readonly TableName $table,
        public readonly array $parts,
        public readonly ?IndexType $type,
        public readonly ?string $keyBlockSize,
        public readonly ?string $comment,
        public readonly ?bool $visible,
        public readonly ?string $parser,
        public readonly ?string $engineAttribute,
        public readonly ?string $secondaryEngineAttribute,
        public readonly ?AlterAlgorithm $algorithm,
        public readonly ?AlterLock $lock,
    )
    {
        parent::__construct(StatementKind::CreateIndex);
    }

    /**
     * @return list<TableName|IndexPart>
     */
    public function getChildren(): array
    {
        return [$this->table, ...$this->parts];
    }

    public function isInplaceWithoutLock(): bool
    {
        return $this->algorithm === AlterAlgorithm::Inplace && $this->lock === AlterLock::None;
    }

}
