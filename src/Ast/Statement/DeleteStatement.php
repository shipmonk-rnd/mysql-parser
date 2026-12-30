<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Query\TableReference;
use ShipMonk\MySqlParser\Ast\Query\WithClause;

/**
 * DELETE: `DELETE FROM table` is a SingleTableDeleteStatement, the forms with a list of table references are a MultiTableDeleteStatement
 *
 * @api
 */
abstract class DeleteStatement extends Statement
{

    /**
     * @param list<DmlOption> $options        `LOW_PRIORITY`, `QUICK`, `IGNORE`
     * @param string|null     $optimizerHints text in the `/*+` comment, e.g. `NO_MERGE(t)`; the parser does not check it
     */
    public function __construct(
        public readonly ?WithClause $with,
        public readonly array $options,
        public readonly ?Expression $where,
        public readonly ?string $optimizerHints,
    )
    {
        parent::__construct(StatementKind::Delete);
    }

    /**
     * Table references that the statement reads, like UpdateStatement::$tables. The tables that lose rows are among them.
     * A join is one element: find(NamedTable::class) on an element gives the single tables.
     * Tables in the WHERE and WITH clauses are not in the list.
     *
     * @return non-empty-list<TableReference>
     */
    abstract public function getTables(): array;

}
