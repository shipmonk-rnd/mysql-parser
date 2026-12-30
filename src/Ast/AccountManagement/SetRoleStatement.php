<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `SET ROLE {role, ... | NONE | DEFAULT | ALL [EXCEPT role, ...]}`
 *
 * @api
 */
final class SetRoleStatement extends Statement
{

    public function __construct(
        public readonly RoleSet $roles,
    )
    {
        parent::__construct(StatementKind::SetRole);
    }

    /**
     * @return list<RoleSet>
     */
    public function getChildren(): array
    {
        return [$this->roles];
    }

}
