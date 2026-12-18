<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * Hash of `IDENTIFIED WITH plugin AS 'hash'`, or the challenge response of `FINISH REGISTRATION`: a string or a hexadecimal number
 *
 * @api
 */
final class AuthenticationString extends Node
{

    /**
     * @param string $value decoded text of a string, source text of a hexadecimal number
     */
    public function __construct(
        public readonly string $value,
        public readonly bool $isHexadecimal,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
