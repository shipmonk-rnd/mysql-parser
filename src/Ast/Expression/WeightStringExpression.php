<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Ddl\DataType;

/**
 * `WEIGHT_STRING(expression [AS {CHAR | BINARY}(length)])`
 *
 * @api
 */
final class WeightStringExpression extends Expression
{

    /**
     * @param list<string> $numbers the three numbers of the undocumented form `WEIGHT_STRING(expression, length, weights, flags)`, as written
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly ?DataType $type,
        public readonly array $numbers,
    )
    {
    }

    /**
     * @return list<Expression|DataType>
     */
    public function getChildren(): array
    {
        return self::collect($this->expression, $this->type);
    }

}
