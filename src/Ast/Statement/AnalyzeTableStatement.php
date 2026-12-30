<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `ANALYZE [NO_WRITE_TO_BINLOG | LOCAL] TABLE table, ... [{UPDATE | DROP} HISTOGRAM ON column, ...]`
 *
 * @api
 */
final class AnalyzeTableStatement extends TableMaintenanceStatement
{

    /**
     * @param non-empty-list<TableName> $tables
     * @param bool                      $noWriteToBinlog true for NO_WRITE_TO_BINLOG or LOCAL
     * @param HistogramAction|null      $histogram       null when the statement only analyzes the tables
     */
    public function __construct(
        array $tables,
        public readonly bool $noWriteToBinlog,
        public readonly ?HistogramAction $histogram,
    )
    {
        parent::__construct(StatementKind::AnalyzeTable, $tables);
    }

    /**
     * @return list<TableName|HistogramAction>
     */
    public function getChildren(): array
    {
        return $this->histogram === null ? $this->tables : [...$this->tables, $this->histogram];
    }

}
