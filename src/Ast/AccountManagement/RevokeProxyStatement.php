<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `REVOKE [IF EXISTS] PROXY ON account FROM accounts [IGNORE UNKNOWN USER]`
 *
 * @api
 */
final class RevokeProxyStatement extends Statement
{

    /**
     * @param non-empty-list<Account> $from
     */
    public function __construct(
        public readonly bool $ifExists,
        public readonly Account $proxiedUser,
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
        return [$this->proxiedUser, ...$this->from];
    }

}
