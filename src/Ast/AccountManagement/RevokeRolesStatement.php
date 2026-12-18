<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `REVOKE [IF EXISTS] roles FROM accounts [IGNORE UNKNOWN USER]`
 *
 * @api
 */
final class RevokeRolesStatement extends Statement
{

    /**
     * @param non-empty-list<AccountName> $roles
     * @param non-empty-list<Account>     $from
     */
    public function __construct(
        public readonly bool $ifExists,
        public readonly array $roles,
        public readonly array $from,
        public readonly bool $ignoreUnknownUser,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<Account>
     */
    public function getChildren(): array
    {
        return [...$this->roles, ...$this->from];
    }

}
