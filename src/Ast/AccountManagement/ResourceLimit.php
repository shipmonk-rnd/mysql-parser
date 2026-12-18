<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `MAX_QUERIES_PER_HOUR n` and the other resource limits
 *
 * @api
 */
final class ResourceLimit extends Node
{

    /**
     * @param string $count number as written
     */
    public function __construct(
        public readonly ResourceLimitType $type,
        public readonly string $count,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
