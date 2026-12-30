<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * The tree does not hold the ODBC escape `{OJ ...}`. As on the server, a join without a condition before the escape joins the first table in it:
 * `a JOIN {OJ b LEFT JOIN c ON 1}` is `(a JOIN b) LEFT JOIN c ON 1`. The inner join then has no complete text of its own:
 * its getSql() is `a JOIN {OJ b`.
 *
 * @api
 */
final class JoinedTable extends TableReference
{

    /**
     * @param list<string> $using
     */
    public function __construct(
        public readonly TableReference $left,
        public readonly JoinType $type,
        public readonly TableReference $right,
        public readonly ?Expression $on,
        public readonly array $using,
    )
    {
    }

    /**
     * @return list<TableReference|Expression>
     */
    public function getChildren(): array
    {
        return self::collect($this->left, $this->right, $this->on);
    }

}
