<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * @api
 */
final class TruncateTableStatement extends Statement
{

    public function __construct(
        public readonly TableName $table,
    )
    {
        parent::__construct(StatementKind::TruncateTable);
    }

    /**
     * @return list<TableName>
     */
    public function getChildren(): array
    {
        return [$this->table];
    }

}
