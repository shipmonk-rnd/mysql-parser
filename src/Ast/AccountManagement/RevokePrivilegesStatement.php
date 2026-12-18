<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `REVOKE [IF EXISTS] privileges ON level FROM accounts [IGNORE UNKNOWN USER]`
 *
 * @api
 */
final class RevokePrivilegesStatement extends Statement
{

    /**
     * @param AllPrivileges|non-empty-list<Privilege> $privileges
     * @param PrivilegeObjectType|null                $objectType null when not given
     * @param non-empty-list<Account>                 $from
     */
    public function __construct(
        public readonly bool $ifExists,
        public readonly AllPrivileges|array $privileges,
        public readonly ?PrivilegeObjectType $objectType,
        public readonly PrivilegeLevel $level,
        public readonly array $from,
        public readonly bool $ignoreUnknownUser,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<AllPrivileges|Privilege|PrivilegeLevel|Account>
     */
    public function getChildren(): array
    {
        return self::collect($this->privileges, $this->level, $this->from);
    }

}
