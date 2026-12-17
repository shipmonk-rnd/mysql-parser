<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * @api
 */
final class DropIndexStatement extends Statement
{

    /**
     * @param string|null $algorithm upper-case value of ALGORITHM
     * @param string|null $lock      upper-case value of LOCK
     */
    public function __construct(
        public readonly string $index,
        public readonly QualifiedName $table,
        public readonly ?string $algorithm,
        public readonly ?string $lock,
    )
    {
        parent::__construct(StatementKind::DropIndex);
    }

    public function isInplaceWithoutLock(): bool
    {
        return $this->algorithm === AlterTableStatement::ALGORITHM_INPLACE && $this->lock === AlterTableStatement::LOCK_NONE;
    }

}
