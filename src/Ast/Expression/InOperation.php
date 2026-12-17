<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class InOperation extends Expression
{

    /**
     * @param non-empty-list<Expression>|Subquery $items
     */
    public function __construct(
        public readonly Expression $operand,
        public readonly bool $not,
        public readonly array|Subquery $items,
    )
    {
    }

}
