<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class UnaryOperation extends Expression
{

    public function __construct(
        public readonly UnaryOperator $operator,
        public readonly Expression $operand,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->operand];
    }

}
