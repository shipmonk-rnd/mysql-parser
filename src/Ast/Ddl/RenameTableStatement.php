<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * @api
 */
final class RenameTableStatement extends Statement
{

    /**
     * @param non-empty-list<array{QualifiedName, QualifiedName}> $renames pairs of the old and the new name
     */
    public function __construct(
        public readonly array $renames,
    )
    {
        parent::__construct(StatementKind::RenameTable);
    }

}
