<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Ddl\DataType;

/**
 * `CAST(expression AS type [ARRAY])` or `CONVERT(expression, type)`
 *
 * @api
 */
final class CastExpression extends Expression
{

    /**
     * @param bool $array true for a multi-valued index part: `CAST(... AS type ARRAY)`
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly DataType $type,
        public readonly bool $array,
    )
    {
    }

    /**
     * @return list<Expression|DataType>
     */
    public function getChildren(): array
    {
        return [$this->expression, $this->type];
    }

}
