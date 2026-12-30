<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;

/**
 * `[(column, ...)] query` of INSERT and REPLACE. The query can also be `TABLE t` or `VALUES ROW(...)`.
 *
 * @api
 */
final class InsertQuery extends InsertSource
{

    /**
     * @param list<Identifier> $columns columns of the target table; empty without a column list and for `()`, which are the same on the server
     */
    public function __construct(
        public readonly array $columns,
        public readonly QueryExpression $query,
    )
    {
    }

    public function getTargetColumns(): array
    {
        return $this->columns;
    }

    /**
     * @return list<Identifier|QueryExpression>
     */
    public function getChildren(): array
    {
        return [...$this->columns, $this->query];
    }

}
