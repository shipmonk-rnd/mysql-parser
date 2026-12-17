<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class IsOperation extends Expression
{

    /**
     * @param string $value `NULL`, `TRUE`, `FALSE` or `UNKNOWN`
     */
    public function __construct(
        public readonly Expression $operand,
        public readonly bool $not,
        public readonly string $value,
    )
    {
    }

}
