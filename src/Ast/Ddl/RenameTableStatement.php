<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * @api
 */
final class RenameTableStatement extends Statement
{

    /**
     * @param non-empty-list<TableRename> $renames
     */
    public function __construct(
        public readonly array $renames,
    )
    {
        parent::__construct(StatementKind::RenameTable);
    }

    /**
     * @return list<TableRename>
     */
    public function getChildren(): array
    {
        return $this->renames;
    }

}
