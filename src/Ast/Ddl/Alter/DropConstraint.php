<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `DROP CONSTRAINT name`: the constraint is a foreign key, a check, a unique key or the primary key
 *
 * @api
 */
final class DropConstraint extends AlterAction
{

    public function __construct(
        public readonly string $name,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
