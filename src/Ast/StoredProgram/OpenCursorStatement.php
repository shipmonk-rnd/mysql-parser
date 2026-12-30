<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `OPEN cursor`
 *
 * @api
 */
final class OpenCursorStatement extends Statement
{

    public function __construct(
        public readonly string $cursor,
    )
    {
        parent::__construct(StatementKind::OpenCursor);
    }

    public function getChildren(): array
    {
        return [];
    }

}
