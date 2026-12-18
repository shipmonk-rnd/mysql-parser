<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterAction;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * @api
 */
final class AlterTableStatement extends Statement
{

    /**
     * @param list<AlterAction>                          $actions
     * @param list<TableOption>                          $options      table options, e.g. `ENGINE = InnoDB` or `COMMENT = ...`
     * @param bool|null                                  $validation   true for WITH VALIDATION, false for WITHOUT VALIDATION, null when not given
     * @param PartitioningClause|RemovePartitioning|null $partitioning `PARTITION BY ...` or `REMOVE PARTITIONING` after the actions
     */
    public function __construct(
        public readonly QualifiedName $table,
        public readonly array $actions,
        public readonly array $options,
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
        return self::collectInSourceOrder($this->table, $this->actions, $this->options, $this->partitioning);
    }

    public function isInstant(): bool
    {
        return $this->algorithm === AlterAlgorithm::Instant;
    }

    public function isInplaceWithoutLock(): bool
    {
        return $this->algorithm === AlterAlgorithm::Inplace && $this->lock === AlterLock::None;
    }

}
