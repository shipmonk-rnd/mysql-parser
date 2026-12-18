<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Query\OrderByItem;
use ShipMonk\MySqlParser\Ast\Query\WindowSpecification;

/**
 * Call of `GROUP_CONCAT([DISTINCT] expression, ... [ORDER BY ...] [SEPARATOR string])`
 *
 * @api
 */
final class GroupConcatExpression extends AggregateFunctionCall
{

    /**
     * @param non-empty-list<Expression>      $arguments the values to join
     * @param list<OrderByItem>               $orderBy
     * @param WindowSpecification|string|null $over      window specification or window name
     */
    public function __construct(
        bool $distinct,
        array $arguments,
        public readonly array $orderBy,
        public readonly ?Literal $separator,
        WindowSpecification|string|null $over,
    )
    {
        parent::__construct('GROUP_CONCAT', $distinct, $arguments, $over);
    }

    /**
     * @return list<Expression|OrderByItem|WindowSpecification>
     */
    public function getChildren(): array
    {
        return self::collect($this->arguments, $this->orderBy, $this->separator, $this->over instanceof WindowSpecification ? $this->over : null);
    }

}
