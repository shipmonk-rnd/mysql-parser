<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Query\LimitClause;
use ShipMonk\MySqlParser\Ast\Query\NamedTable;
use ShipMonk\MySqlParser\Ast\Query\OrderByItem;
use ShipMonk\MySqlParser\Ast\Query\WithClause;

/**
 * `DELETE FROM table [[AS] alias] [PARTITION (...)] [WHERE ...] [ORDER BY ...] [LIMIT ...]`
 *
 * @api
 */
final class SingleTableDeleteStatement extends DeleteStatement
{

    /**
     * @param list<DmlOption>   $options        `LOW_PRIORITY`, `QUICK`, `IGNORE`
     * @param NamedTable        $table          table that loses rows. The server accepts no index hints here.
     * @param list<OrderByItem> $orderBy
     * @param string|null       $optimizerHints text in the `/*+` comment, e.g. `NO_MERGE(t)`; the parser does not check it
     */
    public function __construct(
        ?WithClause $with,
        array $options,
        public readonly NamedTable $table,
        ?Expression $where,
        public readonly array $orderBy,
        public readonly ?LimitClause $limit,
        ?string $optimizerHints,
    )
    {
        parent::__construct($with, $options, $where, $optimizerHints);
    }

    /**
     * @return array{NamedTable}
     */
    public function getTables(): array
    {
        return [$this->table];
    }

    public function getChildren(): array
    {
        return self::collect($this->with, $this->table, $this->where, $this->orderBy, $this->limit);
    }

}
