<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * How the server computes a generated column: `[GENERATED ALWAYS] AS (expression) [VIRTUAL | STORED]`
 *
 * @api
 */
final class GeneratedColumn extends Node
{

    /**
     * @param Expression                  $expression expression without its parentheses
     * @param GeneratedColumnStorage|null $storage    null when not given: the server uses VIRTUAL
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly ?GeneratedColumnStorage $storage,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->expression];
    }

}
