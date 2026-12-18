<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `old TO new` of RENAME USER
 *
 * @api
 */
final class AccountRename extends Node
{

    public function __construct(
        public readonly Account $from,
        public readonly Account $to,
    )
    {
    }

    /**
     * @return list<Account>
     */
    public function getChildren(): array
    {
        return [$this->from, $this->to];
    }

}
