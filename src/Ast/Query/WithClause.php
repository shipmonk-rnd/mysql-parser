<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * @api
 */
final class WithClause extends Node
{

    /**
     * @param non-empty-list<CommonTableExpression> $expressions
     */
    public function __construct(
        public readonly bool $recursive,
        public readonly array $expressions,
    )
    {
    }

    /**
     * @return list<CommonTableExpression>
     */
    public function getChildren(): array
    {
        return $this->expressions;
    }

}
