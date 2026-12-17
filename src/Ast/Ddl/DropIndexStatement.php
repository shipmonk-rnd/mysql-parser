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

    public function __construct(
        public readonly string $index,
        public readonly QualifiedName $table,
        public readonly ?AlterAlgorithm $algorithm,
        public readonly ?AlterLock $lock,
    )
    {
        parent::__construct(StatementKind::DropIndex);
    }

    /**
     * @return list<QualifiedName>
     */
    public function getChildren(): array
    {
        return [$this->table];
    }

    public function isInplaceWithoutLock(): bool
    {
        return $this->algorithm === AlterAlgorithm::Inplace && $this->lock === AlterLock::None;
    }

}
