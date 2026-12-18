<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * `DEFAULT`: the default roles of the account
 *
 * @api
 */
final class DefaultRoles extends RoleSet
{

    public function getChildren(): array
    {
        return [];
    }

}
