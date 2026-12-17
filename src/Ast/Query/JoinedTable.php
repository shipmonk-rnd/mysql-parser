<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * @api
 */
final class JoinedTable extends TableReference
{

    /**
     * @param string       $type  upper-case join type, e.g. `JOIN`, `INNER JOIN`, `LEFT JOIN`, `NATURAL LEFT JOIN`, `STRAIGHT_JOIN`
     * @param list<string> $using
     */
    public function __construct(
        public readonly TableReference $left,
        public readonly string $type,
        public readonly TableReference $right,
        public readonly ?Expression $on,
        public readonly array $using,
    )
    {
    }

}
