<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Query\TableReference;
use ShipMonk\MySqlParser\Ast\Query\WithClause;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `DELETE target, ... FROM table_references [WHERE ...]` or `DELETE FROM target, ... USING table_references [WHERE ...]`.
 * The two forms are the same on the server. ORDER BY and LIMIT are not valid in them.
 *
 * @api
 */
final class MultiTableDeleteStatement extends DeleteStatement
{

    /**
     * @param list<DmlOption>                $options        `LOW_PRIORITY`, `QUICK`, `IGNORE`
     * @param non-empty-list<TableName>      $targets        tables that lose rows. A target is the name or the alias of a table in $tables. The parser does not check it.
     * @param non-empty-list<TableReference> $tables         table references that the statement reads; a join is one element
     * @param string|null                    $optimizerHints text in the `/*+` comment, e.g. `NO_MERGE(t)`; the parser does not check it
     */
    public function __construct(
        ?WithClause $with,
        array $options,
        public readonly array $targets,
        public readonly array $tables,
        ?Expression $where,
        ?string $optimizerHints,
    )
    {
        parent::__construct($with, $options, $where, $optimizerHints);
    }

    public function getTables(): array
    {
        return $this->tables;
    }

    public function getChildren(): array
    {
        return self::collect($this->with, $this->targets, $this->tables, $this->where);
    }

}
