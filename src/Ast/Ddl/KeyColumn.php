<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;

/**
 * Column of a key: `name[(prefix length)] [ASC | DESC]`. The server uses the direction for the index that it creates for a foreign key.
 *
 * @api
 */
final class KeyColumn extends Node
{

    /**
     * @param string|null $prefixLength digits as written. The grammar of a foreign key accepts it, but the server does not create a foreign key with it.
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $prefixLength,
        public readonly ?SortDirection $direction,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
