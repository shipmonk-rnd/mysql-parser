<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;

/**
 * Call of an aggregate function, e.g. `COUNT(*)`, `SUM(DISTINCT a)`, `MAX(a) OVER w` or `GROUP_CONCAT(a)`.
 * A loadable aggregate function is a PlainFunctionCall, because its call looks the same.
 *
 * @api
 */
abstract class AggregateFunctionCall extends FunctionCall
{

    /**
     * @param non-empty-list<Expression>      $arguments `COUNT(*)` has an Asterisk
     * @param WindowSpecification|string|null $over      window specification or window name
     */
    public function __construct(
        string $name,
        public readonly bool $distinct,
        public readonly array $arguments,
        public readonly WindowSpecification|string|null $over,
    )
    {
        parent::__construct($name);
    }

}
