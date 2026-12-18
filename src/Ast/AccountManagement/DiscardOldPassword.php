<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `DISCARD OLD PASSWORD` of ALTER USER
 *
 * @api
 */
final class DiscardOldPassword extends Node
{

    public function getChildren(): array
    {
        return [];
    }

}
