<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Query\LimitClause;
use ShipMonk\MySqlParser\Ast\Query\OrderByItem;
use ShipMonk\MySqlParser\Ast\Query\TableReference;
use ShipMonk\MySqlParser\Ast\Query\WithClause;
use ShipMonk\MySqlParser\Ast\TableName;

/**
 * @api
 */
final class DeleteStatement extends Statement
{

    /**
     * @param list<DmlOption>           $options        `LOW_PRIORITY`, `QUICK`, `IGNORE`
     * @param non-empty-list<TableName> $targets        tables that lose rows; in the multi-table form, a target can be an alias
     * @param string|null               $alias          alias of the table, only in the single-table form
     * @param list<string>              $partitions     partitions of the table, only in the single-table form
     * @param list<TableReference>      $references     table references of the multi-table form, empty for the single-table form
     * @param list<OrderByItem>         $orderBy
     * @param string|null               $optimizerHints text in the `/*+` comment, e.g. `NO_MERGE(t)`; the parser does not check it
     */
    public function __construct(
        public readonly ?WithClause $with,
        public readonly array $options,
        public readonly array $targets,
        public readonly ?string $alias,
        public readonly array $partitions,
        public readonly array $references,
        public readonly ?Expression $where,
        public readonly array $orderBy,
        public readonly ?LimitClause $limit,
        public readonly ?string $optimizerHints,
    )
    {
        parent::__construct(StatementKind::Delete);
    }

    public function getChildren(): array
    {
        return self::collect($this->with, $this->targets, $this->references, $this->where, $this->orderBy, $this->limit);
    }

}
