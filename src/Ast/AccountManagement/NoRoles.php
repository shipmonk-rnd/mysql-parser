<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * `NONE`
 *
 * @api
 */
final class NoRoles extends RoleSet
{

    public function getChildren(): array
    {
        return [];
    }

}
