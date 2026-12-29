<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\QueryExpression;

/**
 * Query of CREATE TABLE: `[IGNORE | REPLACE] [AS] query`
 *
 * @api
 */
final class CreateTableAsQuery extends Node
{

    /**
     * @param DuplicateHandling|null $duplicateHandling null when not given: a duplicate row is an error
     */
    public function __construct(
        public readonly QueryExpression $query,
        public readonly ?DuplicateHandling $duplicateHandling,
    )
    {
    }

    /**
     * @return list<QueryExpression>
     */
    public function getChildren(): array
    {
        return [$this->query];
    }

}
