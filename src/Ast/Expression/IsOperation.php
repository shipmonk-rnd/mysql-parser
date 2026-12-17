<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class IsOperation extends Expression
{

    public function __construct(
        public readonly Expression $operand,
        public readonly bool $not,
        public readonly TruthValue $value,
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
