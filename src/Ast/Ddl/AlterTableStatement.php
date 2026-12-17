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

    public const ALGORITHM_INSTANT = 'INSTANT';
    public const ALGORITHM_INPLACE = 'INPLACE';
    public const ALGORITHM_COPY = 'COPY';
    public const LOCK_NONE = 'NONE';

    /**
     * @param list<AlterAction> $actions
     * @param list<TableOption> $options    table options, e.g. `ENGINE = InnoDB` or `COMMENT = ...`
     * @param string|null       $algorithm  upper-case value of ALGORITHM: `DEFAULT`, `INSTANT`, `INPLACE`, `COPY`
     * @param string|null       $lock       upper-case value of LOCK: `DEFAULT`, `NONE`, `SHARED`, `EXCLUSIVE`
     * @param bool|null         $validation true for WITH VALIDATION, false for WITHOUT VALIDATION, null when not given
     */
    public function __construct(
        public readonly QualifiedName $table,
        public readonly array $actions,
        public readonly array $options,
        public readonly ?string $algorithm,
        public readonly ?string $lock,
        public readonly ?bool $validation,
        public readonly ?PartitioningClause $partitioning,
        public readonly bool $removePartitioning,
    )
    {
        parent::__construct(StatementKind::AlterTable);
    }

    public function isInstant(): bool
    {
        return $this->algorithm === self::ALGORITHM_INSTANT;
    }

    public function isInplaceWithoutLock(): bool
    {
        return $this->algorithm === self::ALGORITHM_INPLACE && $this->lock === self::LOCK_NONE;
    }

}
