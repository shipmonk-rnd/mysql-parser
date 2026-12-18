<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `GRANT roles TO accounts [WITH ADMIN OPTION]`
 *
 * @api
 */
final class GrantRolesStatement extends Statement
{

    /**
     * @param non-empty-list<AccountName> $roles
     * @param non-empty-list<Account>     $to
     */
    public function __construct(
        public readonly array $roles,
        public readonly array $to,
        public readonly bool $withAdminOption,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<Account>
     */
    public function getChildren(): array
    {
        return [...$this->roles, ...$this->to];
    }

}
