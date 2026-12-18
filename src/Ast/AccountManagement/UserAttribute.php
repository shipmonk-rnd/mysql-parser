<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `COMMENT '...'` or `ATTRIBUTE '...'`
 *
 * @api
 */
final class UserAttribute extends Node
{

    public function __construct(
        public readonly UserAttributeType $type,
        public readonly string $value,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
