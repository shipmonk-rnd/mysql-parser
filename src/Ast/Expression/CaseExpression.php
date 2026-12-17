<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class CaseExpression extends Expression
{

    /**
     * @param non-empty-list<array{Expression, Expression}> $branches pairs of WHEN and THEN expressions
     */
    public function __construct(
        public readonly ?Expression $subject,
        public readonly array $branches,
        public readonly ?Expression $else,
    )
    {
    }

}
