<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class BinaryOperation extends Expression
{

    /**
     * @param string $symbol the operator as written, upper-case, e.g. `&&` for BinaryOperator::And
     */
    public function __construct(
        public readonly Expression $left,
        public readonly BinaryOperator $operator,
        public readonly Expression $right,
        public readonly string $symbol,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->left, $this->right];
    }

}
