<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `operand [NOT] REGEXP pattern`. RLIKE is a synonym of REGEXP.
 *
 * @api
 */
final class RegexpOperation extends Expression
{

    public function __construct(
        public readonly Expression $operand,
        public readonly bool $not,
        public readonly Expression $pattern,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->operand, $this->pattern];
    }

}
