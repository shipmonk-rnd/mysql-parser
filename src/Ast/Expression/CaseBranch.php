<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `WHEN when THEN then` of a CaseExpression
 *
 * @api
 */
final class CaseBranch extends Node
{

    public function __construct(
        public readonly Expression $when,
        public readonly Expression $then,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->when, $this->then];
    }

}
