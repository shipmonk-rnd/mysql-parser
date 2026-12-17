<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class BetweenOperation extends Expression
{

    public function __construct(
        public readonly Expression $operand,
        public readonly bool $not,
        public readonly Expression $low,
        public readonly Expression $high,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->operand, $this->low, $this->high];
    }

}
