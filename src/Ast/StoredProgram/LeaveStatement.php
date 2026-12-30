<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `LEAVE label`: ends the block or the loop with the label
 *
 * @api
 */
final class LeaveStatement extends Statement
{

    public function __construct(
        public readonly string $label,
    )
    {
        parent::__construct(StatementKind::Leave);
    }

    public function getChildren(): array
    {
        return [];
    }

}
