<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `TIMESTAMPDIFF(unit, from, to)`: the number of units from the first date to the second one
 *
 * @api
 */
final class TimestampDiffExpression extends FunctionCall
{

    public function __construct(
        public readonly IntervalUnit $unit,
        public readonly Expression $from,
        public readonly Expression $to,
    )
    {
        parent::__construct('TIMESTAMPDIFF');
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->from, $this->to];
    }

}
