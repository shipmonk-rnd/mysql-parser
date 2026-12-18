<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\DataType;

/**
 * `CAST(expression AS type [ARRAY])` or `CONVERT(expression, type)`
 *
 * @api
 */
final class CastExpression extends FunctionCall
{

    /**
     * @param 'CAST'|'CONVERT' $name
     * @param bool             $array true for a multi-valued index part: `CAST(... AS type ARRAY)`
     */
    public function __construct(
        string $name,
        public readonly Expression $expression,
        public readonly DataType $type,
        public readonly bool $array,
    )
    {
        parent::__construct($name);
    }

    /**
     * @return list<Expression|DataType>
     */
    public function getChildren(): array
    {
        return [$this->expression, $this->type];
    }

}
