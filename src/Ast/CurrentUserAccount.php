<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

/**
 * `CURRENT_USER` or `CURRENT_USER()` as an account
 *
 * @api
 */
final class CurrentUserAccount extends Account
{

    public function getChildren(): array
    {
        return [];
    }

}
