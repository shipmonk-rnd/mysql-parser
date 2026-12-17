<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Query\LimitClause;
use ShipMonk\MySqlParser\Ast\Query\OrderByItem;
use ShipMonk\MySqlParser\Ast\Query\TableReference;
use ShipMonk\MySqlParser\Ast\Query\WithClause;

/**
 * @api
 */
final class UpdateStatement extends Statement
{

    /**
     * @param list<DmlOption>                  $options        `LOW_PRIORITY`, `IGNORE`
     * @param non-empty-list<TableReference>   $tables
     * @param non-empty-list<ColumnAssignment> $assignments
     * @param list<OrderByItem>                $orderBy
     * @param string|null                      $optimizerHints text in the `/*+` comment, e.g. `NO_MERGE(t)`; the parser does not check it
     */
    public function __construct(
        public readonly ?WithClause $with,
        public readonly array $options,
        public readonly array $tables,
        public readonly array $assignments,
        public readonly ?Expression $where,
        public readonly array $orderBy,
        public readonly ?LimitClause $limit,
        public readonly ?string $optimizerHints = null,
    )
    {
        parent::__construct(StatementKind::Update);
    }

    public function getChildren(): array
    {
        return self::collect($this->with, $this->tables, $this->assignments, $this->where, $this->orderBy, $this->limit);
    }

}
