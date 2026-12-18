<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * New authentication of an account in ALTER USER
 *
 * @api
 */
final class AuthenticationChange extends Node
{

    /**
     * @param Password|null $replace current password after `REPLACE`
     */
    public function __construct(
        public readonly Authentication $authentication,
        public readonly ?Password $replace,
        public readonly bool $retainCurrentPassword,
    )
    {
    }

    /**
     * @return list<Authentication|Password>
     */
    public function getChildren(): array
    {
        return self::collect($this->authentication, $this->replace);
    }

}
