<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `{identifier expression}`, e.g. `{d '2020-01-01'}`
 *
 * @api
 */
final class OdbcEscape extends Expression
{

    public function __construct(
        public readonly string $identifier,
        public readonly Expression $expression,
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
