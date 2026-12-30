<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use function is_array;

/**
 * `ALTER USER [IF EXISTS] account [change], ... [REQUIRE ...] [WITH ...] [options] [COMMENT | ATTRIBUTE ...]`. `USER()` is a CurrentUserAccount.
 *
 * @api
 */
final class AlterUserStatement extends Statement
{

    /**
     * @param non-empty-list<AlterUserSpecification>               $users
     * @param TlsRequirementType|non-empty-list<TlsAttribute>|null $tlsRequirement REQUIRE clause, null when not given
     * @param list<ResourceLimit>                                  $resourceLimits
     * @param list<AccountOption>                                  $accountOptions
     */
    public function __construct(
        public readonly bool $ifExists,
        public readonly array $users,
        public readonly TlsRequirementType|array|null $tlsRequirement,
        public readonly array $resourceLimits,
        public readonly array $accountOptions,
        public readonly ?UserAttribute $attribute,
    )
    {
        parent::__construct(StatementKind::AlterUser);
    }

    /**
     * @return list<AlterUserSpecification|TlsAttribute|ResourceLimit|AccountOption|UserAttribute>
     */
    public function getChildren(): array
    {
        return self::collect($this->users, is_array($this->tlsRequirement) ? $this->tlsRequirement : null, $this->resourceLimits, $this->accountOptions, $this->attribute);
    }

    /**
     * With RANDOM PASSWORD, the server sends the generated passwords.
     */
    public function returnsRowset(): bool
    {
        return $this->find(RandomPassword::class) !== [];
    }

}
