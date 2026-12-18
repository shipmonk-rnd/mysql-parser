<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `GRANT PROXY ON account TO accounts [WITH GRANT OPTION]`
 *
 * @api
 */
final class GrantProxyStatement extends Statement
{

    /**
     * @param non-empty-list<Account> $to
     */
    public function __construct(
        public readonly Account $proxiedUser,
        public readonly array $to,
        public readonly bool $withGrantOption,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<Account>
     */
    public function getChildren(): array
    {
        return [$this->proxiedUser, ...$this->to];
    }

}
