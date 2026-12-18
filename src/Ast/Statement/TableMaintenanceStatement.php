<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * ANALYZE, CHECK, CHECKSUM, OPTIMIZE or REPAIR of tables. The server sends a result set of status rows: at least one row for each table, and more for some statements, e.g. one row for each column of a histogram.
 *
 * @api
 */
abstract class TableMaintenanceStatement extends Statement
{

    /**
     * @param non-empty-list<QualifiedName> $tables
     */
    public function __construct(
        public readonly array $tables,
    )
    {
        parent::__construct(StatementKind::TableMaintenance);
    }

    /**
     * @return list<Node>
     */
    public function getChildren(): array
    {
        return $this->tables;
    }

}
