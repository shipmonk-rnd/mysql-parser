<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * @api
 */
final class OrderByItem extends Node
{

    /**
     * @param string|null $direction `ASC` or `DESC`
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly ?string $direction,
    )
    {
    }

}
