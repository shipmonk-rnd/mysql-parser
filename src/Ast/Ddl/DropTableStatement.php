<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * @api
 */
final class DropTableStatement extends Statement
{

    /**
     * @param non-empty-list<TableName> $tables
     */
    public function __construct(
        public readonly array $tables,
        public readonly bool $temporary,
        public readonly bool $ifExists,
        public readonly ?DropBehavior $behavior,
    )
    {
        parent::__construct(StatementKind::DropTable);
    }

    /**
     * @return list<TableName>
     */
    public function getChildren(): array
    {
        return $this->tables;
    }

    /**
     * The server does not commit the open transaction for DROP TEMPORARY TABLE.
     */
    public function isDdl(): bool
    {
        return !$this->temporary && parent::isDdl();
    }

}
