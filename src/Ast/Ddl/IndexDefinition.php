<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Index or key constraint: `{INDEX | KEY}`, `UNIQUE`, `PRIMARY KEY`, `FULLTEXT`, `SPATIAL`
 *
 * @api
 */
final class IndexDefinition extends TableElement
{

    /**
     * @param bool                      $hasConstraintKeyword true when the definition starts with CONSTRAINT
     * @param string|null               $constraintName       name after CONSTRAINT
     * @param non-empty-list<IndexPart> $parts
     * @param bool|null                 $visible              true for VISIBLE, false for INVISIBLE, null when not given
     */
    public function __construct(
        public readonly IndexKind $kind,
        public readonly bool $hasConstraintKeyword,
        public readonly ?string $constraintName,
        public readonly ?string $name,
        public readonly array $parts,
        public readonly ?IndexAlgorithm $algorithm,
        public readonly ?string $keyBlockSize,
        public readonly ?string $comment,
        public readonly ?bool $visible,
        public readonly ?string $parser,
        public readonly ?string $engineAttribute,
        public readonly ?string $secondaryEngineAttribute,
    )
    {
    }

    /**
     * @return list<IndexPart>
     */
    public function getChildren(): array
    {
        return $this->parts;
    }

}
