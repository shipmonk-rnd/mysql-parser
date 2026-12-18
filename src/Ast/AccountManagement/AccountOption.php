<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * Password or lock option, e.g. `ACCOUNT LOCK` or `PASSWORD HISTORY 5`
 *
 * @api
 */
final class AccountOption extends Node
{

    /**
     * @param string|null $value number as written for the types that have one, see AccountOptionType; null otherwise
     */
    public function __construct(
        public readonly AccountOptionType $type,
        public readonly ?string $value,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
