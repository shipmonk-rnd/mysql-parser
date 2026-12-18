<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `RANDOM PASSWORD`, or `TO RANDOM` of SET PASSWORD: the server generates the password
 *
 * @api
 */
final class RandomPassword extends Node
{

    public function getChildren(): array
    {
        return [];
    }

}
