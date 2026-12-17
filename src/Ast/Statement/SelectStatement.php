<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Query\QueryExpression;

/**
 * Top level query: SELECT, TABLE, VALUES, a set operation or a query in parentheses
 *
 * @api
 */
final class SelectStatement extends Statement
{

    public function __construct(
        public readonly QueryExpression $query,
    )
    {
        parent::__construct(StatementKind::Select);
    }

    /**
     * @return list<QueryExpression>
     */
    public function getChildren(): array
    {
        return [$this->query];
    }

    public function returnsRowset(): bool
    {
        return $this->query->getInto() === null;
    }

}
