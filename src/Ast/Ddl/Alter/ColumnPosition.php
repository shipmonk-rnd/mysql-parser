<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `FIRST` or `AFTER column`
 *
 * @api
 */
final class ColumnPosition extends Node
{

    /**
     * @param string|null $after null for FIRST
     */
    public function __construct(
        public readonly ?string $after,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

    public function isFirst(): bool
    {
        return $this->after === null;
    }

}
