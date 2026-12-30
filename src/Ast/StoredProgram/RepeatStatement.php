<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `[label:] REPEAT statement; ... UNTIL until END REPEAT [label]`
 *
 * @api
 */
final class RepeatStatement extends Statement
{

    /**
     * @param non-empty-list<Statement> $statements
     * @param Expression                $until      the loop ends when it is true
     */
    public function __construct(
        public readonly ?string $label,
        public readonly array $statements,
        public readonly Expression $until,
    )
    {
        parent::__construct(StatementKind::Repeat);
    }

    /**
     * @return list<Statement|Expression>
     */
    public function getChildren(): array
    {
        return [...$this->statements, $this->until];
    }

}
