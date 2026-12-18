<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Privilege with a keyword, e.g. `SELECT (a, b)` or `CREATE VIEW`
 *
 * @api
 */
final class StaticPrivilege extends Privilege
{

    /**
     * @param list<string> $columns column list, empty when not given
     */
    public function __construct(
        public readonly PrivilegeType $type,
        public readonly array $columns,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
