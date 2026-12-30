<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Statement\Statement;

/**
 * `IF condition THEN statement; ...` or `ELSEIF condition THEN statement; ...` of an IfStatement
 *
 * @api
 */
final class IfStatementBranch extends Node
{

    /**
     * @param non-empty-list<Statement> $statements
     */
    public function __construct(
        public readonly Expression $condition,
        public readonly array $statements,
    )
    {
    }

    /**
     * @return list<Expression|Statement>
     */
    public function getChildren(): array
    {
        return [$this->condition, ...$this->statements];
    }

}
