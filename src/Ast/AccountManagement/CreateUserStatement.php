<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use function is_array;

/**
 * `CREATE USER [IF NOT EXISTS] account [IDENTIFIED ...], ... [DEFAULT ROLE ...] [REQUIRE ...] [WITH ...] [options] [COMMENT | ATTRIBUTE ...]`
 *
 * @api
 */
final class CreateUserStatement extends Statement
{

    /**
     * @param non-empty-list<UserSpecification>                    $users
     * @param list<AccountName>                                    $defaultRoles   roles after DEFAULT ROLE, empty when not given
     * @param TlsRequirementType|non-empty-list<TlsAttribute>|null $tlsRequirement REQUIRE clause, null when not given
     * @param list<ResourceLimit>                                  $resourceLimits
     * @param list<AccountOption>                                  $accountOptions
     */
    public function __construct(
        public readonly bool $ifNotExists,
        public readonly array $users,
        public readonly array $defaultRoles,
        public readonly TlsRequirementType|array|null $tlsRequirement,
        public readonly array $resourceLimits,
        public readonly array $accountOptions,
        public readonly ?UserAttribute $attribute,
    )
    {
        parent::__construct(StatementKind::CreateUser);
    }

    /**
     * @return list<UserSpecification|AccountName|TlsAttribute|ResourceLimit|AccountOption|UserAttribute>
     */
    public function getChildren(): array
    {
        return self::collect($this->users, $this->defaultRoles, is_array($this->tlsRequirement) ? $this->tlsRequirement : null, $this->resourceLimits, $this->accountOptions, $this->attribute);
    }

    /**
     * With RANDOM PASSWORD, the server sends the generated passwords.
     * The result is true also for IF NOT EXISTS, but the server sends no result set when it creates no user.
     */
    public function returnsRowset(): bool
    {
        return $this->find(RandomPassword::class) !== [];
    }

}
