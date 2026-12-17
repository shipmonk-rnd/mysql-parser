<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `DROP {INDEX | KEY} name`
 *
 * @api
 */
final class DropIndex extends AlterAction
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
