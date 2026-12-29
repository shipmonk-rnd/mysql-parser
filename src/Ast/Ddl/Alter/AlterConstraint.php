<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `ALTER {CHECK | CONSTRAINT} name [NOT] ENFORCED`: starts or stops the enforcement of a check constraint
 *
 * @api
 */
final class AlterConstraint extends AlterAction
{

    public function __construct(
        public readonly string $name,
        public readonly bool $enforced,
        public readonly ConstraintKeyword $keyword,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
