<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterAction;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\PartitionOperation;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\PartitionOperationKind;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\SetTableOption;
use ShipMonk\MySqlParser\Ast\Query\OrderByItem;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\TableName;
use function in_array;

/**
 * @api
 */
final class AlterTableStatement extends Statement
{

    private const ROWSET_OPERATIONS = [
        PartitionOperationKind::Analyze,
        PartitionOperationKind::Check,
        PartitionOperationKind::Optimize,
        PartitionOperationKind::Repair,
    ];

    /**
     * @param list<AlterAction>                          $actions      also the table options, in the order of the statement. The order can change the result: `CONVERT TO CHARACTER SET utf8mb4, COLLATE utf8mb4_bin` sets the collation of the table, but in the reverse order the server ignores the COLLATE.
     * @param list<OrderByItem>                          $orderBy      items of `ORDER BY`, which the server accepts only once and after all actions; the expression of each item is an Identifier
     * @param bool|null                                  $validation   true for WITH VALIDATION, false for WITHOUT VALIDATION, null when not given
     * @param PartitioningClause|RemovePartitioning|null $partitioning `PARTITION BY ...` or `REMOVE PARTITIONING` after the actions
     */
    public function __construct(
        public readonly TableName $table,
        public readonly array $actions,
        public readonly array $orderBy,
        public readonly ?AlterAlgorithm $algorithm,
        public readonly ?AlterLock $lock,
        public readonly ?bool $validation,
        public readonly PartitioningClause|RemovePartitioning|null $partitioning,
    )
    {
        parent::__construct(StatementKind::AlterTable);
    }

    public function getChildren(): array
    {
        return self::collect($this->table, $this->actions, $this->orderBy, $this->partitioning);
    }

    /**
     * Table options of the SetTableOption actions, without their position between the other actions.
     * The options of partitions are not in the result, but find(TableOption::class) also returns them.
     *
     * @return list<TableOption>
     */
    public function getOptions(): array
    {
        $options = [];

        foreach ($this->actions as $action) {
            if ($action instanceof SetTableOption) {
                $options[] = $action->option;
            }
        }

        return $options;
    }

    public function isInstant(): bool
    {
        return $this->algorithm === AlterAlgorithm::Instant;
    }

    public function isInplaceWithoutLock(): bool
    {
        return $this->algorithm === AlterAlgorithm::Inplace && $this->lock === AlterLock::None;
    }

    /**
     * The server sends a result set for ANALYZE, CHECK, OPTIMIZE and REPAIR PARTITION, as for ANALYZE TABLE.
     */
    public function returnsRowset(): bool
    {
        foreach ($this->actions as $action) {
            if ($action instanceof PartitionOperation && in_array($action->kind, self::ROWSET_OPERATIONS, true)) {
                return true;
            }
        }

        return false;
    }

}
