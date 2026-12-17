<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * @api
 */
final class LimitClause extends Node
{

    public function __construct(
        public readonly Expression $count,
        public readonly ?Expression $offset,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return self::collectInSourceOrder($this->count, $this->offset);
    }

}
