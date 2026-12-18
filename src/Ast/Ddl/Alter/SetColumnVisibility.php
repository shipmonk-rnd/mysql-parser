<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `ALTER [COLUMN] name SET {VISIBLE | INVISIBLE}`
 *
 * @api
 */
final class SetColumnVisibility extends AlterAction
{

    /**
     * @param string $name column name
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $visible,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
