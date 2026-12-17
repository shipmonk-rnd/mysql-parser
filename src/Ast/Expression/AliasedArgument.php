<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `expression [AS] alias` as an argument of a loadable function
 *
 * @api
 */
final class AliasedArgument extends Expression
{

    public function __construct(
        public readonly Expression $expression,
        public readonly string $alias,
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
