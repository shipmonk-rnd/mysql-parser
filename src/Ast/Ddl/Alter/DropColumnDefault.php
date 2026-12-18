<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `ALTER [COLUMN] name DROP DEFAULT`
 *
 * @api
 */
final class DropColumnDefault extends AlterAction
{

    /**
     * @param string $name column name
     */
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
