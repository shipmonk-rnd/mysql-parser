<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;

/**
 * `ALTER USER [IF EXISTS] account n FACTOR {INITIATE REGISTRATION | UNREGISTER | FINISH REGISTRATION SET CHALLENGE_RESPONSE AS '...'}`
 *
 * @api
 */
final class AlterUserRegistrationStatement extends Statement
{

    /**
     * @param string                    $factor            number of the factor, as written
     * @param AuthenticationString|null $challengeResponse value of FINISH REGISTRATION; null for the other actions
     */
    public function __construct(
        public readonly bool $ifExists,
        public readonly Account $user,
        public readonly string $factor,
        public readonly FactorRegistrationAction $action,
        public readonly ?AuthenticationString $challengeResponse,
    )
    {
        parent::__construct(StatementKind::UserManagement);
    }

    /**
     * @return list<Account|AuthenticationString>
     */
    public function getChildren(): array
    {
        return self::collect($this->user, $this->challengeResponse);
    }

}
