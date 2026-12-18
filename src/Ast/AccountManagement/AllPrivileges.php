<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `ALL [PRIVILEGES]` of GRANT and REVOKE
 *
 * @api
 */
final class AllPrivileges extends Node
{

    public function getChildren(): array
    {
        return [];
    }

}
