<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `DROP CONSTRAINT name`: the server looks for the name among all constraints: foreign keys, checks, unique keys and the primary key.
 * The statement fails when more than one constraint has the name.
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
