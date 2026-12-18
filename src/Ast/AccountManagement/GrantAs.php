<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `AS user [WITH ROLE ...]` of GRANT
 *
 * @api
 */
final class GrantAs extends Node
{

    /**
     * @param RoleSet|null $roles roles after WITH ROLE, null when not given
     */
    public function __construct(
        public readonly Account $user,
        public readonly ?RoleSet $roles,
    )
    {
    }

    /**
     * @return list<Account|RoleSet>
     */
    public function getChildren(): array
    {
        return self::collect($this->user, $this->roles);
    }

}
