<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `SUBJECT '...'`, `ISSUER '...'` or `CIPHER '...'` after REQUIRE
 *
 * @api
 */
final class TlsAttribute extends Node
{

    public function __construct(
        public readonly TlsAttributeType $type,
        public readonly string $value,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
