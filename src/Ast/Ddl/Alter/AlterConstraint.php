<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `ALTER {CHECK | CONSTRAINT} name [NOT] ENFORCED`
 *
 * @api
 */
final class AlterConstraint extends AlterAction
{

    /**
     * @param bool $isCheckKeyword true for `ALTER CHECK`, false for `ALTER CONSTRAINT`
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $enforced,
        public readonly bool $isCheckKeyword,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
