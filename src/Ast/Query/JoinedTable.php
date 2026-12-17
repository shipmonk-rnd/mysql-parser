<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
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
