<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `CREATE ROLE [IF NOT EXISTS] role, ...`
 *
 * @api
 */
final class CreateRoleStatement extends Statement
{

    /**
     * @param non-empty-list<AccountName> $roles
     */
    public function __construct(
        public readonly bool $ifNotExists,
        public readonly array $roles,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<AccountName>
     */
    public function getChildren(): array
    {
        return $this->roles;
    }

}
