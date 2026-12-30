<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `SET DEFAULT ROLE {role, ... | NONE | ALL} TO role, ...`
 *
 * @api
 */
final class SetDefaultRoleStatement extends Statement
{

    /**
     * @param non-empty-list<AccountName> $to
     */
    public function __construct(
        public readonly NamedRoles|NoRoles|AllRoles $roles,
        public readonly array $to,
    )
    {
        parent::__construct(StatementKind::SetDefaultRole);
    }

    /**
     * @return list<RoleSet|AccountName>
     */
    public function getChildren(): array
    {
        return [$this->roles, ...$this->to];
    }

}
