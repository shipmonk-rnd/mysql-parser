<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `INTERVAL value unit`
 *
 * @api
 */
final class IntervalExpression extends Expression
{

    /**
     * @param string $unit upper-case unit, e.g. `DAY` or `HOUR_MINUTE`
     */
    public function __construct(
        public readonly Expression $value,
        public readonly string $unit,
    )
    {
    }

}
