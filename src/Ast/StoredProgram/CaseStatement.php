<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `CASE [subject] WHEN when THEN statement; ... [ELSE statement; ...] END CASE` in a stored program.
 * The CASE operator is a CaseExpression.
 *
 * @api
 */
final class CaseStatement extends Statement
{

    /**
     * @param Expression|null                     $subject  the server compares it with $when of each branch. When it is null, $when is a condition.
     * @param non-empty-list<CaseStatementBranch> $branches
     * @param non-empty-list<Statement>|null      $else     null without ELSE. The server then raises an error when no branch matches.
     */
    public function __construct(
        public readonly ?Expression $subject,
        public readonly array $branches,
        public readonly ?array $else,
    )
    {
        parent::__construct(StatementKind::Case);
    }

    /**
     * @return list<Expression|CaseStatementBranch|Statement>
     */
    public function getChildren(): array
    {
        return self::collect($this->subject, $this->branches, $this->else);
    }

}
