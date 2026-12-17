<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class ExistsExpression extends Expression
{

    public function __construct(
        public readonly Subquery $subquery,
    )
    {
    }

    /**
     * @return list<Subquery>
     */
    public function getChildren(): array
    {
        return [$this->subquery];
    }

}
