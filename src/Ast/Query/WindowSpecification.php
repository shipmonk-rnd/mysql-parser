<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * @api
 */
final class WindowSpecification extends Node
{

    /**
     * @param string|null       $name        name of the window in a WINDOW clause
     * @param string|null       $baseWindow  name of the window that this one extends
     * @param list<Expression>  $partitionBy
     * @param list<OrderByItem> $orderBy
     */
    public function __construct(
        public readonly ?string $name,
        public readonly ?string $baseWindow,
        public readonly array $partitionBy,
        public readonly array $orderBy,
        public readonly bool $hasFrame,
    )
    {
    }

    /**
     * @return list<Expression|OrderByItem>
     */
    public function getChildren(): array
    {
        return [...$this->partitionBy, ...$this->orderBy];
    }

}
