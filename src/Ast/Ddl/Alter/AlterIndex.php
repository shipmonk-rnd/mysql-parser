<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * `ALTER INDEX name {VISIBLE | INVISIBLE}`
 *
 * @api
 */
final class AlterIndex extends AlterAction
{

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
