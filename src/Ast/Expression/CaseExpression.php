<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class CaseExpression extends Expression
{

    /**
     * @param non-empty-list<CaseBranch> $branches
     */
    public function __construct(
        public readonly ?Expression $subject,
        public readonly array $branches,
        public readonly ?Expression $else,
    )
    {
    }

    /**
     * @return list<Expression|CaseBranch>
     */
    public function getChildren(): array
    {
        return self::collect($this->subject, $this->branches, $this->else);
    }

}
