<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `[label:] BEGIN [declaration; ...] [statement; ...] END [label]` in a stored program
 *
 * @api
 */
final class BlockStatement extends Statement
{

    /**
     * @param list<Declaration> $declarations in the source order. All declarations come before the statements.
     * @param list<Statement>   $statements
     */
    public function __construct(
        public readonly ?string $label,
        public readonly array $declarations,
        public readonly array $statements,
    )
    {
        parent::__construct(StatementKind::Block);
    }

    /**
     * @return list<Declaration|Statement>
     */
    public function getChildren(): array
    {
        return [...$this->declarations, ...$this->statements];
    }

}
