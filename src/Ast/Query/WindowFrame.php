<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `{ROWS | RANGE | GROUPS} {start | BETWEEN start AND end} [EXCLUDE ...]`
 *
 * @api
 */
final class WindowFrame extends Node
{

    /**
     * @param WindowFrameBound|null $end null for the form without BETWEEN; the frame then ends at the current row
     */
    public function __construct(
        public readonly WindowFrameUnit $unit,
        public readonly WindowFrameBound $start,
        public readonly ?WindowFrameBound $end,
        public readonly ?WindowFrameExclusion $exclusion,
    )
    {
    }

    /**
     * @return list<WindowFrameBound>
     */
    public function getChildren(): array
    {
        return self::collect($this->start, $this->end);
    }

}
