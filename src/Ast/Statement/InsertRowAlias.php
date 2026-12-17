<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `AS alias [(column, ...)]` after the values of INSERT. ON DUPLICATE KEY UPDATE reads the new row with it.
 *
 * @api
 */
final class InsertRowAlias extends Node
{

    /**
     * @param list<string> $columns column aliases; empty when the alias has no column list
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
