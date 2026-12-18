<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Privilege with a name, e.g. `BACKUP_ADMIN`
 *
 * @api
 */
final class DynamicPrivilege extends Privilege
{

    /**
     * @param string       $name    name as written, without quotes
     * @param list<string> $columns column list, empty when not given
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
