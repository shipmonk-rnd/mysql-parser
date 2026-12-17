<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `@variable := value` inside an expression
 *
 * @api
 */
final class Assignment extends Expression
{

    public function __construct(
        public readonly UserVariable $variable,
        public readonly Expression $value,
    )
    {
    }

}
