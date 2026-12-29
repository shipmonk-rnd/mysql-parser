<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `ALTER CONSTRAINT name [NOT] ENFORCED`: the server looks for the name among all constraints: foreign keys, checks, unique keys and the primary key.
 * The statement fails when the name is not the name of a check, or when more than one constraint has the name.
 *
 * @api
 */
final class AlterConstraint extends AlterAction
{

    public function __construct(
        public readonly string $name,
        public readonly bool $enforced,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
