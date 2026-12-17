<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `TIMESTAMPADD(unit, amount, date)`
 *
 * @api
 */
final class TimestampAddExpression extends FunctionCall
{

    public function __construct(
        public readonly IntervalUnit $unit,
        public readonly Expression $amount,
        public readonly Expression $date,
    )
    {
        parent::__construct('TIMESTAMPADD');
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->amount, $this->date];
    }

}
