<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * @api
 */
final class DropTableStatement extends Statement
{

    /**
     * @param non-empty-list<QualifiedName> $tables
     * @param string|null                   $behavior `RESTRICT` or `CASCADE`
     */
    public function __construct(
        public readonly array $tables,
        public readonly bool $temporary,
        public readonly bool $ifExists,
        public readonly ?string $behavior,
    )
    {
        parent::__construct(StatementKind::DropTable);
    }

    /**
     * The server does not commit the open transaction for DROP TEMPORARY TABLE.
     */
    public function isDdl(): bool
    {
        return !$this->temporary && parent::isDdl();
    }

}
