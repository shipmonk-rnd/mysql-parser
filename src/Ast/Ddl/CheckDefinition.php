<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * @api
 */
final class CheckDefinition extends TableElement
{

    /**
     * @param bool        $hasConstraintKeyword true when the definition starts with CONSTRAINT
     * @param string|null $constraintName       name after CONSTRAINT
     * @param bool|null   $enforced             true for ENFORCED, false for NOT ENFORCED, null when not given
     */
    public function __construct(
        public readonly bool $hasConstraintKeyword,
        public readonly ?string $constraintName,
        public readonly Expression $expression,
        public readonly ?bool $enforced,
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
