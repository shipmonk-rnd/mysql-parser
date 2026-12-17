<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `CONVERT(expression USING charset)`
 *
 * @api
 */
final class ConvertUsingExpression extends FunctionCall
{

    public function __construct(
        public readonly Expression $expression,
        public readonly string $charset,
    )
    {
        parent::__construct('CONVERT');
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->expression];
    }

}
