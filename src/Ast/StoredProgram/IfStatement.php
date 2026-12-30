<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `IF condition THEN statement; ... [ELSEIF condition THEN statement; ...] [ELSE statement; ...] END IF`
 *
 * @api
 */
final class IfStatement extends Statement
{

    /**
     * @param non-empty-list<IfStatementBranch> $branches the IF branch, then the ELSEIF branches
     * @param non-empty-list<Statement>|null    $else     null without ELSE. The server rejects an empty ELSE.
     */
    public function __construct(
        public readonly array $branches,
        public readonly ?array $else,
    )
    {
        parent::__construct(StatementKind::If);
    }

    /**
     * @return list<IfStatementBranch|Statement>
     */
    public function getChildren(): array
    {
        return self::collect($this->branches, $this->else);
    }

}
