<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * Query with its optional WITH, ORDER BY, LIMIT, INTO and locking clauses
 *
 * @api
 */
final class QueryExpression extends Node
{

    /**
     * @param list<OrderByItem>   $orderBy
     * @param IntoClause|null     $into    INTO at the end of the query. INTO after the select list is in SelectSpecification.
     * @param list<LockingClause> $locking
     */
    public function __construct(
        public readonly ?WithClause $with,
        public readonly QueryBody $body,
        public readonly array $orderBy,
        public readonly ?LimitClause $limit,
        public readonly ?IntoClause $into,
        public readonly array $locking,
    )
    {
    }

    public function getChildren(): array
    {
        // INTO can be before or after the locking clauses
        return self::collectInSourceOrder($this->with, $this->body, $this->orderBy, $this->limit, $this->into, $this->locking);
    }

    /**
     * INTO clause of the query. In a set operation, the last query block has it.
     */
    public function getInto(): ?IntoClause
    {
        return $this->into ?? self::getIntoOfBody($this->body);
    }

    private static function getIntoOfBody(QueryBody $body): ?IntoClause
    {
        return match (true) {
            $body instanceof SelectSpecification => $body->into,
            $body instanceof SetOperation => self::getIntoOfBody($body->right),
            $body instanceof ParenthesizedQuery => $body->query->getInto(),
            default => null,
        };
    }

}
