<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\SortDirection;

/**
 * Column of a foreign key: `name[(length)] [ASC | DESC]`. The server uses the direction for the index that it creates for the foreign key.
 *
 * @api
 */
final class ForeignKeyColumn extends Node
{

    /**
     * @param string|null $length prefix length. The grammar accepts it, but the server does not create a foreign key with it.
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $length,
        public readonly ?SortDirection $direction,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
