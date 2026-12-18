<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Literal;

/**
 * `JSON_TABLE(expression, path COLUMNS (...)) [AS] alias`
 *
 * @api
 */
final class JsonTable extends TableReference
{

    /**
     * @param non-empty-list<JsonTableColumn> $columns
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly Literal $path,
        public readonly array $columns,
        public readonly ?string $alias,
    )
    {
    }

    /**
     * @return list<Expression|JsonTableColumn>
     */
    public function getChildren(): array
    {
        return [$this->expression, $this->path, ...$this->columns];
    }

}
