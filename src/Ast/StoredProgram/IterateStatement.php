<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `ITERATE label`: starts the loop with the label again
 *
 * @api
 */
final class IterateStatement extends Statement
{

    public function __construct(
        public readonly string $label,
    )
    {
        parent::__construct(StatementKind::Iterate);
    }

    public function getChildren(): array
    {
        return [];
    }

}
