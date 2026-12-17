<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Query\OrderByItem;

/**
 * `ORDER BY column [ASC | DESC], ...`
 *
 * @api
 */
final class OrderBy extends AlterAction
{

    /**
     * @param non-empty-list<OrderByItem> $items the expression of each item is an Identifier
     */
    public function __construct(
        public readonly array $items,
    )
    {
    }

    /**
     * @return list<OrderByItem>
     */
    public function getChildren(): array
    {
        return $this->items;
    }

}
