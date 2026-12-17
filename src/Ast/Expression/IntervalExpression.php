<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `INTERVAL value unit`
 *
 * @api
 */
final class IntervalExpression extends Expression
{

    public function __construct(
        public readonly Expression $value,
        public readonly IntervalUnit $unit,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->value];
    }

}
