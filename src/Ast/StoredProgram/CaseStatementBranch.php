<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Statement\Statement;

/**
 * `WHEN when THEN statement; ...` of a CaseStatement
 *
 * @api
 */
final class CaseStatementBranch extends Node
{

    /**
     * @param non-empty-list<Statement> $statements
     */
    public function __construct(
        public readonly Expression $when,
        public readonly array $statements,
    )
    {
    }

    /**
     * @return list<Expression|Statement>
     */
    public function getChildren(): array
    {
        return [$this->when, ...$this->statements];
    }

}
