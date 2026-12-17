<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class BinaryOperation extends Expression
{

    /**
     * @param string $operator upper-case operator, e.g. `AND`, `OR`, `XOR`, `=`, `<=>`, `+`, `DIV`, `REGEXP`, `SOUNDS LIKE`, `MEMBER OF`.
     *                         The symbols `||` and `&&` are `OR` and `AND`, see $symbol.
     * @param string $symbol   the operator as written, upper-case
     */
    public function __construct(
        public readonly Expression $left,
        public readonly string $operator,
        public readonly Expression $right,
        public readonly string $symbol,
    )
    {
    }

}
