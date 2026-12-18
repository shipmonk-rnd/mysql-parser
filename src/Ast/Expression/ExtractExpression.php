<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `EXTRACT(unit FROM expression)`
 *
 * @api
 */
final class ExtractExpression extends FunctionCall
{

    public function __construct(
        public readonly IntervalUnit $unit,
        public readonly Expression $expression,
    )
    {
        parent::__construct('EXTRACT');
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->expression];
    }

}
