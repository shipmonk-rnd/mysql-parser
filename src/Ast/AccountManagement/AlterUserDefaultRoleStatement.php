<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `ALTER USER [IF EXISTS] account DEFAULT ROLE {ALL | NONE | role, ...}`
 *
 * @api
 */
final class AlterUserDefaultRoleStatement extends Statement
{

    public function __construct(
        public readonly bool $ifExists,
        public readonly Account $user,
        public readonly NamedRoles|NoRoles|AllRoles $roles,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<Account|RoleSet>
     */
    public function getChildren(): array
    {
        return [$this->user, $this->roles];
    }

}
