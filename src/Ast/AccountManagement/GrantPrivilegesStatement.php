<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `GRANT privileges ON level TO accounts [WITH GRANT OPTION] [AS user [WITH ROLE ...]]`
 *
 * @api
 */
final class GrantPrivilegesStatement extends Statement
{

    /**
     * @param AllPrivileges|non-empty-list<Privilege> $privileges
     * @param PrivilegeObjectType|null                $objectType null when not given
     * @param non-empty-list<Account>                 $to
     */
    public function __construct(
        public readonly AllPrivileges|array $privileges,
        public readonly ?PrivilegeObjectType $objectType,
        public readonly PrivilegeLevel $level,
        public readonly array $to,
        public readonly bool $withGrantOption,
        public readonly ?GrantAs $as,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<AllPrivileges|Privilege|PrivilegeLevel|Account|GrantAs>
     */
    public function getChildren(): array
    {
        return self::collect($this->privileges, $this->level, $this->to, $this->as);
    }

}
