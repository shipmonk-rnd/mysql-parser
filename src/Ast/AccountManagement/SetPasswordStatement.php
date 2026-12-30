<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `SET PASSWORD [FOR account] {= '...' | TO RANDOM} [REPLACE '...'] [RETAIN CURRENT PASSWORD]`
 *
 * @api
 */
final class SetPasswordStatement extends Statement
{

    /**
     * @param Account|null  $user    account after FOR, null for the current user
     * @param Password|null $replace current password after REPLACE
     */
    public function __construct(
        public readonly ?Account $user,
        public readonly Password|RandomPassword $password,
        public readonly ?Password $replace,
        public readonly bool $retainCurrentPassword,
    )
    {
        parent::__construct(StatementKind::SetPassword);
    }

    /**
     * @return list<Account|Password|RandomPassword>
     */
    public function getChildren(): array
    {
        return self::collect($this->user, $this->password, $this->replace);
    }

    /**
     * With TO RANDOM, the server sends the generated password.
     */
    public function returnsRowset(): bool
    {
        return $this->password instanceof RandomPassword;
    }

}
