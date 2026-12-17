<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;

/**
 * Aggregate function, e.g. `COUNT(*)`, `SUM(DISTINCT a)` or `MAX(a) OVER w`. GROUP_CONCAT has a node of its own.
 *
 * @api
 */
final class AggregateFunctionCall extends Expression
{

    /**
     * @param string                          $name      upper-case function name
     * @param non-empty-list<Expression>      $arguments one argument, except for COUNT(DISTINCT a, b) and JSON_OBJECTAGG(key, value). `COUNT(*)` has an Asterisk.
     * @param WindowSpecification|string|null $over      window specification or window name
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $distinct,
        public readonly array $arguments,
        public readonly WindowSpecification|string|null $over,
    )
    {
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
