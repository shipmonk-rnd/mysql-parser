<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `(a, b)` or `ROW(a, b)`
 *
 * @api
 */
final class RowExpression extends Expression
{

    /**
     * @param non-empty-list<Expression> $items
     */
    public function __construct(
        public readonly array $items,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->items;
    }

}
