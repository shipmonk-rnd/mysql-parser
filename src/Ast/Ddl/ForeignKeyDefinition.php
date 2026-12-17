<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * @api
 */
final class ForeignKeyDefinition extends TableElement
{

    /**
     * @param bool                   $hasConstraintKeyword true when the definition starts with CONSTRAINT
     * @param string|null            $constraintName       name after CONSTRAINT
     * @param string|null            $indexName            name after FOREIGN KEY
     * @param non-empty-list<string> $columns
     */
    public function __construct(
        public readonly bool $hasConstraintKeyword,
        public readonly ?string $constraintName,
        public readonly ?string $indexName,
        public readonly array $columns,
        public readonly ReferenceDefinition $reference,
    )
    {
    }

    /**
     * @return list<ReferenceDefinition>
     */
    public function getChildren(): array
    {
        return [$this->reference];
    }

}
