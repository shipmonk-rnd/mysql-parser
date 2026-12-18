<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `FOR account [USING role, ...]` of SHOW GRANTS
 *
 * @api
 */
final class ShowGrantsTarget extends Node
{

    /**
     * @param list<Account> $roles roles after USING; empty when not given
     */
    public function __construct(
        public readonly Account $account,
        public readonly array $roles,
    )
    {
    }

    /**
     * @return list<Account>
     */
    public function getChildren(): array
    {
        return [$this->account, ...$this->roles];
    }

}
