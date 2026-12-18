<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `DROP USER [IF EXISTS] account, ...`
 *
 * @api
 */
final class DropUserStatement extends Statement
{

    /**
     * @param non-empty-list<Account> $users
     */
    public function __construct(
        public readonly bool $ifExists,
        public readonly array $users,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<Account>
     */
    public function getChildren(): array
    {
        return $this->users;
    }

}
