<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Right side of a comparison with ALL, ANY or SOME
 *
 * @api
 */
final class QuantifiedSubquery extends Expression
{

    /**
     * @param string $quantifier `ALL`, `ANY` or `SOME`
     */
    public function __construct(
        public readonly string $quantifier,
        public readonly Subquery $subquery,
    )
    {
    }

}
