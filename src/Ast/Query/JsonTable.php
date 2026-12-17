<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `JSON_TABLE(expression, path COLUMNS (...)) [AS] alias`
 *
 * @api
 */
final class JsonTable extends TableReference
{

    public function __construct(
        public readonly Expression $expression,
        public readonly ?string $alias,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->expression];
    }

}
