<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `[label:] LOOP statement; ... END LOOP [label]`
 *
 * @api
 */
final class LoopStatement extends Statement
{

    /**
     * @param non-empty-list<Statement> $statements
     */
    public function __construct(
        public readonly ?string $label,
        public readonly array $statements,
    )
    {
        parent::__construct(StatementKind::Loop);
    }

    /**
     * @return list<Statement>
     */
    public function getChildren(): array
    {
        return $this->statements;
    }

}
