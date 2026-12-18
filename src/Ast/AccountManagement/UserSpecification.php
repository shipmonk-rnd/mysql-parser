<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * Account of CREATE USER with its authentication
 *
 * @api
 */
final class UserSpecification extends Node
{

    /**
     * @param Authentication|null  $authentication        first factor; null also for `user AND IDENTIFIED ...`
     * @param list<Authentication> $additionalFactors     the second and the third factor, after `AND`
     * @param Authentication|null  $initialAuthentication `INITIAL AUTHENTICATION IDENTIFIED ...` of a plugin-only first factor
     */
    public function __construct(
        public readonly Account $user,
        public readonly ?Authentication $authentication,
        public readonly array $additionalFactors,
        public readonly ?Authentication $initialAuthentication,
    )
    {
    }

    /**
     * @return list<Account|Authentication>
     */
    public function getChildren(): array
    {
        return self::collect($this->user, $this->authentication, $this->additionalFactors, $this->initialAuthentication);
    }

}
