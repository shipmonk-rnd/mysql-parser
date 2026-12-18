<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `WHERE condition` over the columns of the result
 *
 * @api
 */
final class ShowWhereFilter extends ShowFilter
{

    public function __construct(
        public readonly Expression $condition,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->condition];
    }

}
