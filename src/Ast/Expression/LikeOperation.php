<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class LikeOperation extends Expression
{

    public function __construct(
        public readonly Expression $operand,
        public readonly bool $not,
        public readonly Expression $pattern,
        public readonly ?Expression $escape,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return self::collect($this->operand, $this->pattern, $this->escape);
    }

}
