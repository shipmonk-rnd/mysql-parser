<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `[label:] WHILE condition DO statement; ... END WHILE [label]`
 *
 * @api
 */
final class WhileStatement extends Statement
{

    /**
     * @param non-empty-list<Statement> $statements
     */
    public function __construct(
        public readonly ?string $label,
        public readonly Expression $condition,
        public readonly array $statements,
    )
    {
        parent::__construct(StatementKind::While);
    }

    /**
     * @return list<Expression|Statement>
     */
    public function getChildren(): array
    {
        return [$this->condition, ...$this->statements];
    }

}
