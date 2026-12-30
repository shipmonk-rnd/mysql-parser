<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `FETCH [[NEXT] FROM] cursor INTO variable, ...`
 *
 * @api
 */
final class FetchCursorStatement extends Statement
{

    /**
     * @param non-empty-list<Identifier> $variables variables of the stored program. The server does not accept user variables here.
     */
    public function __construct(
        public readonly string $cursor,
        public readonly array $variables,
    )
    {
        parent::__construct(StatementKind::FetchCursor);
    }

    /**
     * @return list<Identifier>
     */
    public function getChildren(): array
    {
        return $this->variables;
    }

}
