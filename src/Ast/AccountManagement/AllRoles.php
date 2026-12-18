<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\AccountName;

/**
 * `ALL [EXCEPT role, ...]`
 *
 * @api
 */
final class AllRoles extends RoleSet
{

    /**
     * @param list<AccountName> $except roles after EXCEPT, empty when not given
     */
    public function __construct(
        public readonly array $except,
    )
    {
    }

    /**
     * @return list<AccountName>
     */
    public function getChildren(): array
    {
        return $this->except;
    }

}
