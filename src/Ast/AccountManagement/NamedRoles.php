<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\AccountName;

/**
 * List of roles
 *
 * @api
 */
final class NamedRoles extends RoleSet
{

    /**
     * @param non-empty-list<AccountName> $roles
     */
    public function __construct(
        public readonly array $roles,
    )
    {
    }

    /**
     * @return list<AccountName>
     */
    public function getChildren(): array
    {
        return $this->roles;
    }

}
