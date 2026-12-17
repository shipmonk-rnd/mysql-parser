<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `CONVERT(expression USING charset)`
 *
 * @api
 */
final class ConvertUsingExpression extends Expression
{

    public function __construct(
        public readonly Expression $expression,
        public readonly string $charset,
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
