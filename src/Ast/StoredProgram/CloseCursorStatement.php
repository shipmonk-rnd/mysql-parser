<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `CLOSE cursor`
 *
 * @api
 */
final class CloseCursorStatement extends Statement
{

    public function __construct(
        public readonly string $cursor,
    )
    {
        parent::__construct(StatementKind::CloseCursor);
    }

    public function getChildren(): array
    {
        return [];
    }

}
