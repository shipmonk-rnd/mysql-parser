<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `IDENTIFIED BY ...` or `IDENTIFIED WITH plugin [BY ... | AS ...]`
 *
 * @api
 */
final class Authentication extends Node
{

    /**
     * @param string|null                                       $plugin     authentication plugin, null for `IDENTIFIED BY`
     * @param Password|RandomPassword|AuthenticationString|null $credential null for `IDENTIFIED WITH plugin`; an AuthenticationString needs a plugin
     */
    public function __construct(
        public readonly ?string $plugin,
        public readonly Password|RandomPassword|AuthenticationString|null $credential,
    )
    {
    }

    /**
     * @return list<Password|RandomPassword|AuthenticationString>
     */
    public function getChildren(): array
    {
        return self::collect($this->credential);
    }

}
