<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\DataType;

/**
 * `WEIGHT_STRING(expression [AS {CHAR | BINARY}(length)])`
 *
 * @api
 */
final class WeightStringExpression extends FunctionCall
{

    /**
     * @param array{string, string, string}|null $numbers length, weights and flags of the undocumented form `WEIGHT_STRING(expression, length, weights, flags)`, as written
     */
    public function __construct(
        public readonly Expression $expression,
        public readonly ?DataType $type,
        public readonly ?array $numbers,
    )
    {
        parent::__construct('WEIGHT_STRING');
    }

    /**
     * @return list<Expression|DataType>
     */
    public function getChildren(): array
    {
        return self::collect($this->expression, $this->type);
    }

}
