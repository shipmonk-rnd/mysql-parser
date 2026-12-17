<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Right side of a comparison with ALL, ANY or SOME
 *
 * @api
 */
final class QuantifiedSubquery extends Expression
{

    public function __construct(
        public readonly SubqueryQuantifier $quantifier,
        public readonly Subquery $subquery,
    )
    {
    }

    /**
     * @return list<Subquery>
     */
    public function getChildren(): array
    {
        return [$this->subquery];
    }

}
