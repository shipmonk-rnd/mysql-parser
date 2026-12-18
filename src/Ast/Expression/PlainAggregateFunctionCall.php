<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;

/**
 * Aggregate function other than GROUP_CONCAT, e.g. `COUNT(DISTINCT a, b)` or `SUM(a) OVER w`
 *
 * @api
 */
final class PlainAggregateFunctionCall extends AggregateFunctionCall
{

    /**
     * @param non-empty-list<Expression>      $arguments one argument, except for COUNT(DISTINCT a, b) and JSON_OBJECTAGG(key, value)
     * @param WindowSpecification|string|null $over      window specification or window name
     */
    public function __construct(
        public readonly AggregateFunction $function,
        bool $distinct,
        array $arguments,
        WindowSpecification|string|null $over,
    )
    {
        parent::__construct($function->value, $distinct, $arguments, $over);
    }

    /**
     * @return list<Expression|WindowSpecification>
     */
    public function getChildren(): array
    {
        return $this->over instanceof WindowSpecification
            ? [...$this->arguments, $this->over]
            : $this->arguments;
    }

}
