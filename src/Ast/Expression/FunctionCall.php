<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Call of a function. The name decides the class: a function with keywords in its call has a class of its own.
 *
 * @api
 */
abstract class FunctionCall extends Expression
{

    /**
     * @param string $name function name in upper case (ASCII letters only); a synonym keeps its own name, e.g. `SUBSTR`
     */
    public function __construct(
        public readonly string $name,
    )
    {
    }

}
