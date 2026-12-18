<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * Account of ALTER USER with its change
 *
 * @api
 */
final class AlterUserSpecification extends Node
{

    /**
     * @param AuthenticationChange|DiscardOldPassword|non-empty-list<FactorChange>|null $change null when the account has no change of its own
     */
    public function __construct(
        public readonly Account $user,
        public readonly AuthenticationChange|DiscardOldPassword|array|null $change,
    )
    {
    }

    /**
     * @return list<Account|AuthenticationChange|DiscardOldPassword|FactorChange>
     */
    public function getChildren(): array
    {
        return self::collect($this->user, $this->change);
    }

}
