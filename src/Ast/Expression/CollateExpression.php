<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class CollateExpression extends Expression
{

    public function __construct(
        public readonly Expression $expression,
        public readonly string $collation,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->expression];
    }

}
