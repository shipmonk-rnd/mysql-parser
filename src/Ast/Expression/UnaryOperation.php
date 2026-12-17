<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class UnaryOperation extends Expression
{

    /**
     * @param string $operator one of `-`, `+`, `~`, `!`, `NOT`, `BINARY`
     */
    public function __construct(
        public readonly string $operator,
        public readonly Expression $operand,
    )
    {
    }

}
