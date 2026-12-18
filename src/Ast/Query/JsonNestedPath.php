<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Literal;

/**
 * `NESTED PATH path COLUMNS (...)`
 *
 * @api
 */
final class JsonNestedPath extends JsonTableColumn
{

    /**
     * @param non-empty-list<JsonTableColumn> $columns
     */
    public function __construct(
        public readonly Literal $path,
        public readonly array $columns,
    )
    {
    }

    /**
     * @return list<Literal|JsonTableColumn>
     */
    public function getChildren(): array
    {
        return [$this->path, ...$this->columns];
    }

}
