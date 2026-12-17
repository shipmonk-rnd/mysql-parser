<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class MatchAgainst extends Expression
{

    /**
     * @param non-empty-list<Identifier> $columns
     * @param FulltextSearchMode|null    $mode    null when not given
     */
    public function __construct(
        public readonly array $columns,
        public readonly Expression $against,
        public readonly ?FulltextSearchMode $mode,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [...$this->columns, $this->against];
    }

}
