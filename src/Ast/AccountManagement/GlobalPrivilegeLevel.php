<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * `*.*`: all objects of all schemas
 *
 * @api
 */
final class GlobalPrivilegeLevel extends PrivilegeLevel
{

    public function getChildren(): array
    {
        return [];
    }

}
