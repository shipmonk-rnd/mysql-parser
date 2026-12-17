<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class MatchAgainst extends Expression
{

    /**
     * @param non-empty-list<Identifier> $columns
     */
    public function __construct(
        public readonly array $columns,
        public readonly Expression $against,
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
