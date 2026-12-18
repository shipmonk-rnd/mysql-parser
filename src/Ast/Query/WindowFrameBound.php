<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\IntervalExpression;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `CURRENT ROW`, `UNBOUNDED PRECEDING`, `offset PRECEDING`, ...
 *
 * @api
 */
final class WindowFrameBound extends Node
{

    /**
     * @param Literal|Placeholder|IntervalExpression|null $offset only for WindowFrameBoundType::Preceding and Following
     */
    public function __construct(
        public readonly WindowFrameBoundType $type,
        public readonly Literal|Placeholder|IntervalExpression|null $offset,
    )
    {
    }

    /**
     * @return list<Literal|Placeholder|IntervalExpression>
     */
    public function getChildren(): array
    {
        return $this->offset === null ? [] : [$this->offset];
    }

}
