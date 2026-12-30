<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\AccountManagement\AccountOption;
use ShipMonk\MySqlParser\Ast\AccountManagement\AccountOptionType;
use ShipMonk\MySqlParser\Ast\AccountManagement\AccountRename;
use ShipMonk\MySqlParser\Ast\AccountManagement\AllPrivileges;
use ShipMonk\MySqlParser\Ast\AccountManagement\AllRoles;
use ShipMonk\MySqlParser\Ast\AccountManagement\AlterUserDefaultRoleStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\AlterUserRegistrationStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\AlterUserSpecification;
use ShipMonk\MySqlParser\Ast\AccountManagement\AlterUserStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\Authentication;
use ShipMonk\MySqlParser\Ast\AccountManagement\AuthenticationChange;
use ShipMonk\MySqlParser\Ast\AccountManagement\AuthenticationString;
use ShipMonk\MySqlParser\Ast\AccountManagement\CreateRoleStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\CreateUserStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\DefaultRoles;
use ShipMonk\MySqlParser\Ast\AccountManagement\DiscardOldPassword;
use ShipMonk\MySqlParser\Ast\AccountManagement\DropRoleStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\DropUserStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\DynamicPrivilege;
use ShipMonk\MySqlParser\Ast\AccountManagement\FactorAction;
use ShipMonk\MySqlParser\Ast\AccountManagement\FactorChange;
use ShipMonk\MySqlParser\Ast\AccountManagement\FactorRegistrationAction;
use ShipMonk\MySqlParser\Ast\AccountManagement\GlobalPrivilegeLevel;
use ShipMonk\MySqlParser\Ast\AccountManagement\GrantAs;
use ShipMonk\MySqlParser\Ast\AccountManagement\GrantPrivilegesStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\GrantProxyStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\GrantRolesStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\NamedRoles;
use ShipMonk\MySqlParser\Ast\AccountManagement\NoRoles;
use ShipMonk\MySqlParser\Ast\AccountManagement\ObjectPrivilegeLevel;
use ShipMonk\MySqlParser\Ast\AccountManagement\Password;
use ShipMonk\MySqlParser\Ast\AccountManagement\Privilege;
use ShipMonk\MySqlParser\Ast\AccountManagement\PrivilegeLevel;
use ShipMonk\MySqlParser\Ast\AccountManagement\PrivilegeObjectType;
use ShipMonk\MySqlParser\Ast\AccountManagement\PrivilegeType;
use ShipMonk\MySqlParser\Ast\AccountManagement\RandomPassword;
use ShipMonk\MySqlParser\Ast\AccountManagement\RenameUserStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\ResourceLimit;
use ShipMonk\MySqlParser\Ast\AccountManagement\ResourceLimitType;
use ShipMonk\MySqlParser\Ast\AccountManagement\RevokeAllStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\RevokePrivilegesStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\RevokeProxyStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\RevokeRolesStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\SchemaPrivilegeLevel;
use ShipMonk\MySqlParser\Ast\AccountManagement\SetDefaultRoleStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\SetPasswordStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\SetRoleStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\StaticPrivilege;
use ShipMonk\MySqlParser\Ast\AccountManagement\TlsAttribute;
use ShipMonk\MySqlParser\Ast\AccountManagement\TlsAttributeType;
use ShipMonk\MySqlParser\Ast\AccountManagement\TlsRequirementType;
use ShipMonk\MySqlParser\Ast\AccountManagement\UserAttribute;
use ShipMonk\MySqlParser\Ast\AccountManagement\UserAttributeType;
use ShipMonk\MySqlParser\Ast\AccountManagement\UserSpecification;
use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\CurrentUserAccount;
use ShipMonk\MySqlParser\Ast\Statement\Statement;
use ShipMonk\MySqlParser\Ast\StoredProgramName;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_column;
use function count;
use function ltrim;
use function strcmp;
use function strlen;

/**
 * Account management: CREATE, ALTER, DROP and RENAME USER, roles, GRANT, REVOKE, SET PASSWORD, SET ROLE and SET DEFAULT ROLE
 *
 * @internal
 */
final class AccountParser
{

    /**
     * Words that the grammar does not accept as an unquoted role name, besides the reserved words
     */
    private const NON_ROLE_KEYWORDS = [
        'EXECUTE' => true,
        'RESTART' => true,
        'SHUTDOWN' => true,
        'EVENT' => true,
        'FILE' => true,
        'NONE' => true,
        'PROCESS' => true,
        'PROXY' => true,
        'RELOAD' => true,
        'REPLICATION' => true,
        'RESOURCE' => true,
        'SUPER' => true,
    ];

    /**
     * Static privileges of one word, and the first words of the others
     */
    private const PRIVILEGE_KEYWORDS = [
        'SELECT' => true,
        'INSERT' => true,
        'UPDATE' => true,
        'REFERENCES' => true,
        'DELETE' => true,
        'USAGE' => true,
        'INDEX' => true,
        'ALTER' => true,
        'CREATE' => true,
        'DROP' => true,
        'EXECUTE' => true,
        'RELOAD' => true,
        'SHUTDOWN' => true,
        'PROCESS' => true,
        'FILE' => true,
        'GRANT' => true,
        'SHOW' => true,
        'SUPER' => true,
        'LOCK' => true,
        'REPLICATION' => true,
        'EVENT' => true,
        'TRIGGER' => true,
    ];

    private const MAX_UNSIGNED_BIGINT = '18446744073709551615';

    /**
     * Largest number that the server lexer reads as NUM
     */
    private const MAX_NUM = '2147483647';

    private const COLUMN_PRIVILEGES = [
        'SELECT' => true,
        'INSERT' => true,
        'UPDATE' => true,
        'REFERENCES' => true,
    ];

    private readonly TokenStream $tokens;

    public function __construct(
        private readonly ParserSession $session,
    )
    {
        $this->tokens = $session->tokens;
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseGrant(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('GRANT');

        if ($tokens->tryKeyword('PROXY')) {
            $tokens->expectKeyword('ON');
            $proxiedUser = $this->parseUser();
            $tokens->expectKeyword('TO');
            $to = $this->parseUserList();
            $withGrantOption = $tokens->tryKeywords('WITH', 'GRANT', 'OPTION');

            return $tokens->locate(new GrantProxyStatement($proxiedUser, $to, $withGrantOption), $start);
        }

        $privileges = $this->tryParseAllPrivileges();
        $items = $privileges === null ? $this->parsePrivilegeOrRoleList() : [];

        if ($privileges === null && !$tokens->isKeyword('ON')) {
            $roles = $this->toRoles($items);
            $tokens->expectKeyword('TO');
            $to = $this->parseUserList();
            $withAdminOption = $tokens->tryKeywords('WITH', 'ADMIN', 'OPTION');

            return $tokens->locate(new GrantRolesStatement($roles, $to, $withAdminOption), $start);
        }

        $privileges ??= $this->toPrivileges($items);
        $tokens->expectKeyword('ON');
        $objectType = $this->parsePrivilegeObjectType($privileges);
        $level = $this->parsePrivilegeLevel($objectType);
        $tokens->expectKeyword('TO');
        $to = $this->parseUserList();
        $withGrantOption = $tokens->tryKeywords('WITH', 'GRANT', 'OPTION');
        $as = $tokens->isKeyword('AS') ? $this->parseGrantAs() : null;

        return $tokens->locate(new GrantPrivilegesStatement($privileges, $objectType, $level, $to, $withGrantOption, $as), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseRevoke(): Statement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('REVOKE');
        $ifExists = $this->session->tableDdl->tryIfExists();

        if ($tokens->tryKeyword('PROXY')) {
            $tokens->expectKeyword('ON');
            $proxiedUser = $this->parseUser();
            [$from, $ignoreUnknownUser] = $this->parseRevokeFrom();

            return $tokens->locate(new RevokeProxyStatement($ifExists, $proxiedUser, $from, $ignoreUnknownUser), $start);
        }

        $privileges = $this->tryParseAllPrivileges();
        if ($privileges !== null && $tokens->trySymbol(',')) {
            $tokens->expectKeywords('GRANT', 'OPTION');
            [$from, $ignoreUnknownUser] = $this->parseRevokeFrom();

            return $tokens->locate(new RevokeAllStatement($ifExists, $from, $ignoreUnknownUser), $start);
        }

        $items = $privileges === null ? $this->parsePrivilegeOrRoleList() : [];
        if ($privileges === null && !$tokens->isKeyword('ON')) {
            $roles = $this->toRoles($items);
            [$from, $ignoreUnknownUser] = $this->parseRevokeFrom();

            return $tokens->locate(new RevokeRolesStatement($ifExists, $roles, $from, $ignoreUnknownUser), $start);
        }

        $privileges ??= $this->toPrivileges($items);
        $tokens->expectKeyword('ON');
        $objectType = $this->parsePrivilegeObjectType($privileges);
        $level = $this->parsePrivilegeLevel($objectType);
        [$from, $ignoreUnknownUser] = $this->parseRevokeFrom();

        return $tokens->locate(new RevokePrivilegesStatement($ifExists, $privileges, $objectType, $level, $from, $ignoreUnknownUser), $start);
    }

    /**
     * CREATE USER or CREATE ROLE; the current token is USER or ROLE
     *
     * @throws SqlSyntaxException
     */
    public function parseCreate(int $start): Statement
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('ROLE')) {
            $ifNotExists = $this->session->tableDdl->tryIfNotExists();

            return $tokens->locate(new CreateRoleStatement($ifNotExists, $this->parseRoleList()), $start);
        }

        $tokens->expectKeyword('USER');
        $ifNotExists = $this->session->tableDdl->tryIfNotExists();
        $users = [];
        do {
            $users[] = $this->parseUserSpecification();
        } while ($tokens->trySymbol(','));

        $defaultRoles = $tokens->tryKeywords('DEFAULT', 'ROLE') ? $this->parseRoleList() : [];
        [$tlsRequirement, $resourceLimits, $accountOptions, $attribute] = $this->parseUserOptions();

        return $tokens->locate(new CreateUserStatement($ifNotExists, $users, $defaultRoles, $tlsRequirement, $resourceLimits, $accountOptions, $attribute), $start);
    }

    /**
     * ALTER USER; the current token is USER
     *
     * @throws SqlSyntaxException
     */
    public function parseAlterUser(int $start): Statement
    {
        $tokens = $this->tokens;
        $tokens->expectKeyword('USER');
        $ifExists = $this->session->tableDdl->tryIfExists();

        if ($tokens->isKeyword('USER') && $tokens->isSymbol('(', 1)) {
            $userStart = $tokens->getPosition();
            $tokens->skip(2);
            $tokens->expectSymbol(')');
            $user = $tokens->locate(new CurrentUserAccount(), $userStart);
            if ($this->isRegistrationStart()) {
                return $this->parseRegistration($start, $ifExists, $user);
            }

            $specificationStart = $tokens->getPosition();
            if ($tokens->tryKeywords('DISCARD', 'OLD', 'PASSWORD')) {
                $change = $tokens->locate(new DiscardOldPassword(), $specificationStart);
            } else {
                $change = $this->parseAuthenticationChange(pluginAllowed: false);
            }
            $specification = $tokens->locate(new AlterUserSpecification($user, $change), $userStart);

            return $tokens->locate(new AlterUserStatement($ifExists, [$specification], null, [], [], null), $start);
        }

        $userStart = $tokens->getPosition();
        $user = $this->parseUser();

        if ($tokens->isKeywords('DEFAULT', 'ROLE')) {
            $tokens->skip(2);
            $rolesStart = $tokens->getPosition();
            if ($tokens->tryKeyword('ALL')) {
                $roles = $tokens->locate(new AllRoles([]), $rolesStart);
            } elseif ($tokens->tryKeyword('NONE')) {
                $roles = $tokens->locate(new NoRoles(), $rolesStart);
            } else {
                $roles = $tokens->locate(new NamedRoles($this->parseRoleList()), $rolesStart);
            }

            return $tokens->locate(new AlterUserDefaultRoleStatement($ifExists, $user, $roles), $start);
        }

        if ($this->isRegistrationStart()) {
            return $this->parseRegistration($start, $ifExists, $user);
        }

        $users = [];
        while (true) {
            $users[] = $tokens->locate(new AlterUserSpecification($user, $this->tryParseAlterUserChange()), $userStart);
            if (!$tokens->trySymbol(',')) {
                break;
            }
            $userStart = $tokens->getPosition();
            $user = $this->parseUser();
        }

        [$tlsRequirement, $resourceLimits, $accountOptions, $attribute] = $this->parseUserOptions();

        return $tokens->locate(new AlterUserStatement($ifExists, $users, $tlsRequirement, $resourceLimits, $accountOptions, $attribute), $start);
    }

    /**
     * DROP USER or DROP ROLE; the current token is USER or ROLE
     *
     * @throws SqlSyntaxException
     */
    public function parseDrop(int $start): Statement
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('ROLE')) {
            $ifExists = $this->session->tableDdl->tryIfExists();

            return $tokens->locate(new DropRoleStatement($ifExists, $this->parseRoleList()), $start);
        }

        $tokens->expectKeyword('USER');
        $ifExists = $this->session->tableDdl->tryIfExists();

        return $tokens->locate(new DropUserStatement($ifExists, $this->parseUserList()), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    public function parseRenameUser(): RenameUserStatement
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeywords('RENAME', 'USER');

        $renames = [];
        do {
            $renameStart = $tokens->getPosition();
            $from = $this->parseUser();
            $tokens->expectKeyword('TO');
            $renames[] = $tokens->locate(new AccountRename($from, $this->parseUser()), $renameStart);
        } while ($tokens->trySymbol(','));

        return $tokens->locate(new RenameUserStatement($renames), $start);
    }

    /**
     * SET PASSWORD, SET ROLE or SET DEFAULT ROLE; the current token is the word after SET
     *
     * @throws SqlSyntaxException
     */
    public function parseSet(int $start): Statement
    {
        $tokens = $this->tokens;

        if ($tokens->tryKeyword('PASSWORD')) {
            $user = $tokens->tryKeyword('FOR') ? $this->parseUser() : null;
            $passwordStart = $tokens->getPosition();
            if ($tokens->tryKeyword('TO')) {
                $tokens->expectKeyword('RANDOM');
                $password = $tokens->locate(new RandomPassword(), $passwordStart);
            } else {
                if (!$tokens->trySymbol('=')) {
                    $tokens->expectSymbol(':=');
                }
                $password = $this->parsePassword();
            }
            $replace = $tokens->tryKeyword('REPLACE') ? $this->parsePassword() : null;
            $retainCurrentPassword = $tokens->tryKeywords('RETAIN', 'CURRENT', 'PASSWORD');

            return $tokens->locate(new SetPasswordStatement($user, $password, $replace, $retainCurrentPassword), $start);
        }

        if ($tokens->tryKeyword('ROLE')) {
            $rolesStart = $tokens->getPosition();
            if ($tokens->tryKeyword('NONE')) {
                $roles = $tokens->locate(new NoRoles(), $rolesStart);
            } elseif ($tokens->tryKeyword('DEFAULT')) {
                $roles = $tokens->locate(new DefaultRoles(), $rolesStart);
            } elseif ($tokens->tryKeyword('ALL')) {
                $except = $tokens->tryKeyword('EXCEPT') ? $this->parseRoleList() : [];
                $roles = $tokens->locate(new AllRoles($except), $rolesStart);
            } else {
                $roles = $tokens->locate(new NamedRoles($this->parseRoleList()), $rolesStart);
            }

            return $tokens->locate(new SetRoleStatement($roles), $start);
        }

        $tokens->expectKeywords('DEFAULT', 'ROLE');
        $rolesStart = $tokens->getPosition();
        if ($tokens->tryKeyword('NONE')) {
            $roles = $tokens->locate(new NoRoles(), $rolesStart);
        } elseif ($tokens->tryKeyword('ALL')) {
            $roles = $tokens->locate(new AllRoles([]), $rolesStart);
        } else {
            $roles = $tokens->locate(new NamedRoles($this->parseRoleList()), $rolesStart);
        }
        $tokens->expectKeyword('TO');

        return $tokens->locate(new SetDefaultRoleStatement($roles, $this->parseRoleList()), $start);
    }

    /**
     * user: `name[@host]` or CURRENT_USER[()]
     *
     * @throws SqlSyntaxException
     */
    private function parseUser(): Account
    {
        return $this->session->schemaDdl->parseUser();
    }

    /**
     * @return non-empty-list<Account>
     *
     * @throws SqlSyntaxException
     */
    private function parseUserList(): array
    {
        $users = [];
        do {
            $users[] = $this->parseUser();
        } while ($this->tokens->trySymbol(','));

        return $users;
    }

    /**
     * role: `name[@host]`. Some keywords that an account name accepts are not valid as a role name.
     *
     * @throws SqlSyntaxException
     */
    private function parseRole(): AccountName
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $token = $tokens->peek();
        if ($token->type === TokenType::Word && isset(self::NON_ROLE_KEYWORDS[$token->upper])) {
            throw $tokens->error('expected role name');
        }

        $name = $tokens->expectIdentifierOrString('role name');
        $host = $tokens->isSymbol('@') ? $tokens->expectAtAndName() : null;

        return $tokens->locate(new AccountName($name, $host), $start);
    }

    /**
     * @return non-empty-list<AccountName>
     *
     * @throws SqlSyntaxException
     */
    private function parseRoleList(): array
    {
        $roles = [];
        do {
            $roles[] = $this->parseRole();
        } while ($this->tokens->trySymbol(','));

        return $roles;
    }

    /**
     * `ALL [PRIVILEGES]`, which must be the only item of the list
     */
    private function tryParseAllPrivileges(): ?AllPrivileges
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        if (!$tokens->tryKeyword('ALL')) {
            return null;
        }
        $tokens->tryKeyword('PRIVILEGES');

        return $tokens->locate(new AllPrivileges(), $start);
    }

    /**
     * role_or_privilege_list: the keyword after the list decides whether the items are privileges (ON) or roles (TO, FROM)
     *
     * @return non-empty-list<Privilege|AccountName>
     *
     * @throws SqlSyntaxException
     */
    private function parsePrivilegeOrRoleList(): array
    {
        $tokens = $this->tokens;
        $items = [];
        do {
            $start = $tokens->getPosition();
            $token = $tokens->peek();
            if ($token->type === TokenType::Word && isset(self::PRIVILEGE_KEYWORDS[$token->upper])) {
                $type = $this->parseStaticPrivilegeType();
                $columns = isset(self::COLUMN_PRIVILEGES[$type->value]) && $tokens->isSymbol('(') ? $this->session->queries->parseIdentifierList() : [];
                $items[] = $tokens->locate(new StaticPrivilege($type, $columns), $start);
                continue;
            }

            $role = $this->parseRole();
            if ($role->host === null && $tokens->isSymbol('(')) {
                $items[] = $tokens->locate(new DynamicPrivilege($role->user, $this->session->queries->parseIdentifierList()), $start);
                continue;
            }
            $items[] = $role;
        } while ($tokens->trySymbol(','));

        return $items;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseStaticPrivilegeType(): PrivilegeType
    {
        $tokens = $this->tokens;
        $keyword = $tokens->next()->upper;

        $type = match ($keyword) {
            'ALTER' => $tokens->tryKeyword('ROUTINE') ? PrivilegeType::AlterRoutine : PrivilegeType::Alter,
            'CREATE' => $this->parseCreatePrivilegeType(),
            'DROP' => $tokens->tryKeyword('ROLE') ? PrivilegeType::DropRole : PrivilegeType::Drop,
            'GRANT' => $tokens->tryKeyword('OPTION') ? PrivilegeType::GrantOption : null,
            'SHOW' => $tokens->tryKeyword('DATABASES') ? PrivilegeType::ShowDatabases : ($tokens->tryKeyword('VIEW') ? PrivilegeType::ShowView : null),
            'LOCK' => $tokens->tryKeyword('TABLES') ? PrivilegeType::LockTables : null,
            'REPLICATION' => $tokens->tryKeyword('SLAVE') ? PrivilegeType::ReplicationSlave : ($tokens->tryKeyword('CLIENT') ? PrivilegeType::ReplicationClient : null),
            default => PrivilegeType::from($keyword),
        };
        if ($type === null) {
            throw $tokens->error('expected privilege');
        }

        return $type;
    }

    private function parseCreatePrivilegeType(): PrivilegeType
    {
        $tokens = $this->tokens;
        if ($tokens->tryKeywords('TEMPORARY', 'TABLES')) {
            return PrivilegeType::CreateTemporaryTables;
        }

        return match ($tokens->tryAnyKeyword('VIEW', 'ROUTINE', 'USER', 'TABLESPACE', 'ROLE')) {
            'VIEW' => PrivilegeType::CreateView,
            'ROUTINE' => PrivilegeType::CreateRoutine,
            'USER' => PrivilegeType::CreateUser,
            'TABLESPACE' => PrivilegeType::CreateTablespace,
            'ROLE' => PrivilegeType::CreateRole,
            default => PrivilegeType::Create,
        };
    }

    /**
     * @param non-empty-list<Privilege|AccountName> $items
     * @return non-empty-list<AccountName>
     *
     * @throws SqlSyntaxException
     */
    private function toRoles(array $items): array
    {
        $roles = [];
        foreach ($items as $item) {
            if (!$item instanceof AccountName) {
                throw SqlSyntaxException::create('expected role name', $this->tokens->source->text, $item->getStartOffset());
            }
            $roles[] = $item;
        }

        return $roles;
    }

    /**
     * @param non-empty-list<Privilege|AccountName> $items
     * @return non-empty-list<Privilege>
     *
     * @throws SqlSyntaxException
     */
    private function toPrivileges(array $items): array
    {
        $privileges = [];
        foreach ($items as $item) {
            if (!$item instanceof AccountName) {
                $privileges[] = $item;
                continue;
            }
            if ($item->host !== null) {
                throw SqlSyntaxException::create('expected privilege', $this->tokens->source->text, $item->getStartOffset());
            }
            $privilege = new DynamicPrivilege($item->user, []);
            $privilege->setSource($this->tokens->source, $item->getStartOffset(), $item->getEndOffset());
            $privileges[] = $privilege;
        }

        return $privileges;
    }

    /**
     * `[TABLE | FUNCTION | PROCEDURE]`. A routine has no columns, thus a static privilege with a column list is not valid for it.
     *
     * @param AllPrivileges|non-empty-list<Privilege> $privileges
     *
     * @throws SqlSyntaxException
     */
    private function parsePrivilegeObjectType(AllPrivileges|array $privileges): ?PrivilegeObjectType
    {
        $tokens = $this->tokens;
        $objectType = $tokens->tryKeywordOf(PrivilegeObjectType::class);
        if ($objectType === null || $objectType === PrivilegeObjectType::Table || $privileges instanceof AllPrivileges) {
            return $objectType;
        }

        foreach ($privileges as $privilege) {
            if ($privilege instanceof StaticPrivilege && $privilege->columns !== []) {
                throw SqlSyntaxException::create('a routine privilege has no column list', $tokens->source->text, $privilege->getStartOffset());
            }
        }

        return $objectType;
    }

    /**
     * grant_ident: `*`, `*.*`, `schema.*`, `name` or `schema.name`
     *
     * @throws SqlSyntaxException
     */
    private function parsePrivilegeLevel(?PrivilegeObjectType $objectType): PrivilegeLevel
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($tokens->trySymbol('*')) {
            if (!$tokens->trySymbol('.')) {
                return $tokens->locate(new SchemaPrivilegeLevel(null), $start);
            }
            $tokens->expectSymbol('*');

            return $tokens->locate(new GlobalPrivilegeLevel(), $start);
        }

        $name = $tokens->expectIdentifier('schema or object name');
        $schema = null;
        if ($tokens->trySymbol('.')) {
            if ($tokens->trySymbol('*')) {
                return $tokens->locate(new SchemaPrivilegeLevel($name), $start);
            }
            $schema = $name;
            $name = $tokens->expectIdentifierAfterDot();
        }
        $isTable = $objectType === null || $objectType === PrivilegeObjectType::Table;
        $object = $tokens->locate($isTable ? new TableName($schema, $name) : new StoredProgramName($schema, $name), $start);

        return $tokens->locate(new ObjectPrivilegeLevel($object), $start);
    }

    /**
     * `AS user [WITH ROLE {role, ... | ALL [EXCEPT role, ...] | NONE | DEFAULT}]`
     *
     * @throws SqlSyntaxException
     */
    private function parseGrantAs(): GrantAs
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('AS');
        $user = $this->parseUser();

        $roles = null;
        if ($tokens->tryKeywords('WITH', 'ROLE')) {
            $rolesStart = $tokens->getPosition();
            if ($tokens->tryKeyword('NONE')) {
                $roles = $tokens->locate(new NoRoles(), $rolesStart);
            } elseif ($tokens->tryKeyword('DEFAULT')) {
                $roles = $tokens->locate(new DefaultRoles(), $rolesStart);
            } elseif ($tokens->tryKeyword('ALL')) {
                $except = $tokens->tryKeyword('EXCEPT') ? $this->parseRoleList() : [];
                $roles = $tokens->locate(new AllRoles($except), $rolesStart);
            } else {
                $roles = $tokens->locate(new NamedRoles($this->parseRoleList()), $rolesStart);
            }
        }

        return $tokens->locate(new GrantAs($user, $roles), $start);
    }

    /**
     * `FROM user, ... [IGNORE UNKNOWN USER]`
     *
     * @return array{non-empty-list<Account>, bool}
     *
     * @throws SqlSyntaxException
     */
    private function parseRevokeFrom(): array
    {
        $tokens = $this->tokens;
        $tokens->expectKeyword('FROM');
        $from = $this->parseUserList();

        return [$from, $tokens->tryKeywords('IGNORE', 'UNKNOWN', 'USER')];
    }

    /**
     * create_user: `user [identification] [AND identification [AND identification]]`, or `user IDENTIFIED WITH plugin INITIAL AUTHENTICATION ...`
     *
     * @throws SqlSyntaxException
     */
    private function parseUserSpecification(): UserSpecification
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $user = $this->parseUser();

        $authentication = $tokens->isKeyword('IDENTIFIED') ? $this->parseAuthentication() : null;
        $initialAuthentication = null;
        $additionalFactors = [];

        if ($authentication !== null && $authentication->plugin !== null && $authentication->credential === null && $tokens->tryKeywords('INITIAL', 'AUTHENTICATION')) {
            $initialStart = $tokens->getPosition();
            $initialAuthentication = $this->parseAuthentication();
            if ($initialAuthentication->credential === null || ($initialAuthentication->plugin !== null && !$initialAuthentication->credential instanceof AuthenticationString)) {
                $tokens->rewind($initialStart);

                throw $tokens->error('expected IDENTIFIED BY or IDENTIFIED WITH plugin AS');
            }
        } else {
            while (count($additionalFactors) < 2 && $tokens->isKeywords('AND', 'IDENTIFIED')) {
                $tokens->next();
                $additionalFactors[] = $this->parseAuthentication();
            }
        }

        return $tokens->locate(new UserSpecification($user, $authentication, $additionalFactors, $initialAuthentication), $start);
    }

    /**
     * identification: `IDENTIFIED BY {'password' | RANDOM PASSWORD}` or `IDENTIFIED WITH plugin [BY {'password' | RANDOM PASSWORD} | AS 'hash']`
     *
     * @throws SqlSyntaxException
     */
    private function parseAuthentication(): Authentication
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $tokens->expectKeyword('IDENTIFIED');

        $plugin = null;
        if ($tokens->tryKeyword('WITH')) {
            $plugin = $tokens->expectIdentifierOrString('authentication plugin');
            if ($tokens->tryKeyword('AS')) {
                $hash = $this->parseAuthenticationString('authentication string');

                return $tokens->locate(new Authentication($plugin, $hash), $start);
            }
            if (!$tokens->tryKeyword('BY')) {
                return $tokens->locate(new Authentication($plugin, null), $start);
            }
        } else {
            $tokens->expectKeyword('BY');
        }

        $credentialStart = $tokens->getPosition();
        $credential = $tokens->tryKeywords('RANDOM', 'PASSWORD')
            ? $tokens->locate(new RandomPassword(), $credentialStart)
            : $this->parsePassword();

        return $tokens->locate(new Authentication($plugin, $credential), $start);
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parsePassword(): Password
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        return $tokens->locate(new Password($tokens->expectString('password')), $start);
    }

    /**
     * New authentication of ALTER USER: `identification [REPLACE 'password'] [RETAIN CURRENT PASSWORD]`.
     * REPLACE needs a password, RETAIN CURRENT PASSWORD needs a password or a hash.
     *
     * @param bool $pluginAllowed false for `ALTER USER USER()`, which accepts only IDENTIFIED BY
     *
     * @throws SqlSyntaxException
     */
    private function parseAuthenticationChange(bool $pluginAllowed): AuthenticationChange
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        if (!$pluginAllowed && $tokens->isKeywords('IDENTIFIED', 'WITH')) {
            $tokens->next();

            throw $tokens->error('expected BY');
        }

        $authentication = $this->parseAuthentication();
        $credential = $authentication->credential;
        $replaceAllowed = $credential instanceof Password || ($credential instanceof RandomPassword && $authentication->plugin === null);
        $replace = $replaceAllowed && $tokens->tryKeyword('REPLACE') ? $this->parsePassword() : null;
        $retainCurrentPassword = $credential !== null && $tokens->tryKeywords('RETAIN', 'CURRENT', 'PASSWORD');

        return $tokens->locate(new AuthenticationChange($authentication, $replace, $retainCurrentPassword), $start);
    }

    /**
     * Change of one account in the list form of ALTER USER
     *
     * @return AuthenticationChange|DiscardOldPassword|non-empty-list<FactorChange>|null
     *
     * @throws SqlSyntaxException
     */
    private function tryParseAlterUserChange(): AuthenticationChange|DiscardOldPassword|array|null
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();

        if ($tokens->isKeyword('IDENTIFIED')) {
            return $this->parseAuthenticationChange(pluginAllowed: true);
        }
        if ($tokens->tryKeywords('DISCARD', 'OLD', 'PASSWORD')) {
            return $tokens->locate(new DiscardOldPassword(), $start);
        }

        $action = $tokens->isType(TokenType::Integer, 1) && $tokens->isKeyword('FACTOR', 2) ? $tokens->tryKeywordOf(FactorAction::class) : null;
        if ($action === null) {
            return null;
        }

        $changes = [];
        while (true) {
            $factor = $this->parseFactorNumber();
            $tokens->expectKeyword('FACTOR');
            $authentication = $action === FactorAction::Drop ? null : $this->parseAuthentication();
            $changes[] = $tokens->locate(new FactorChange($action, $factor, $authentication), $start);

            $start = $tokens->getPosition();
            if (count($changes) === 2 || !$tokens->isKeyword($action->value) || !$tokens->isType(TokenType::Integer, 1)) {
                return $changes;
            }
            $tokens->next();
        }
    }

    private function isRegistrationStart(): bool
    {
        return $this->tokens->isType(TokenType::Integer) && $this->tokens->isKeyword('FACTOR', 1);
    }

    /**
     * `n FACTOR {INITIATE REGISTRATION | UNREGISTER | FINISH REGISTRATION SET CHALLENGE_RESPONSE AS 'text'}`
     *
     * @throws SqlSyntaxException
     */
    private function parseRegistration(
        int $start,
        bool $ifExists,
        Account $user,
    ): AlterUserRegistrationStatement
    {
        $tokens = $this->tokens;
        $factor = $this->parseFactorNumber();
        $tokens->expectKeyword('FACTOR');

        $challengeResponse = null;
        if ($tokens->tryKeywords('INITIATE', 'REGISTRATION')) {
            $action = FactorRegistrationAction::InitiateRegistration;
        } elseif ($tokens->tryKeyword('UNREGISTER')) {
            $action = FactorRegistrationAction::Unregister;
        } else {
            $tokens->expectKeywords('FINISH', 'REGISTRATION', 'SET', 'CHALLENGE_RESPONSE', 'AS');
            $action = FactorRegistrationAction::FinishRegistration;
            $challengeResponse = $this->parseAuthenticationString('challenge response');
        }

        return $tokens->locate(new AlterUserRegistrationStatement($ifExists, $user, $factor, $action, $challengeResponse), $start);
    }

    /**
     * `[REQUIRE ...] [WITH resource_limit ...] [account_option ...] [COMMENT 'text' | ATTRIBUTE 'json']`, in this order
     *
     * @return array{TlsRequirementType|non-empty-list<TlsAttribute>|null, list<ResourceLimit>, list<AccountOption>, UserAttribute|null}
     *
     * @throws SqlSyntaxException
     */
    private function parseUserOptions(): array
    {
        $tokens = $this->tokens;

        $tlsRequirement = null;
        if ($tokens->tryKeyword('REQUIRE')) {
            $tlsRequirement = $tokens->tryKeywordOf(TlsRequirementType::class) ?? $this->parseTlsAttributes();
        }

        $resourceLimits = [];
        if ($tokens->tryKeyword('WITH')) {
            do {
                $start = $tokens->getPosition();
                $type = $tokens->expectKeywordOf(ResourceLimitType::class);
                $resourceLimits[] = $tokens->locate(new ResourceLimit($type, $this->session->tableDdl->parseNumber()), $start);
            } while ($tokens->isAnyKeyword(...array_column(ResourceLimitType::cases(), 'value')));
        }

        $accountOptions = [];
        while (($option = $this->tryParseAccountOption()) !== null) {
            $accountOptions[] = $option;
        }

        $attribute = null;
        $start = $tokens->getPosition();
        $attributeType = $tokens->tryKeywordOf(UserAttributeType::class);
        if ($attributeType !== null) {
            $attribute = $tokens->locate(new UserAttribute($attributeType, $tokens->expectString()), $start);
        }

        return [$tlsRequirement, $resourceLimits, $accountOptions, $attribute];
    }

    /**
     * `{SUBJECT | ISSUER | CIPHER} 'text' [[AND] ...]`
     *
     * @return non-empty-list<TlsAttribute>
     *
     * @throws SqlSyntaxException
     */
    private function parseTlsAttributes(): array
    {
        $tokens = $this->tokens;
        $attributes = [];
        do {
            $start = $tokens->getPosition();
            $type = $tokens->expectKeywordOf(TlsAttributeType::class);
            $attributes[] = $tokens->locate(new TlsAttribute($type, $tokens->expectString()), $start);
            $hasAnd = $tokens->tryKeyword('AND');
        } while ($hasAnd || $tokens->isAnyKeyword('SUBJECT', 'ISSUER', 'CIPHER'));

        return $attributes;
    }

    /**
     * @throws SqlSyntaxException
     */
    private function tryParseAccountOption(): ?AccountOption
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $value = null;

        if ($tokens->tryKeyword('ACCOUNT')) {
            $type = $tokens->expectAnyKeyword('LOCK', 'UNLOCK') === 'LOCK' ? AccountOptionType::AccountLock : AccountOptionType::AccountUnlock;
        } elseif ($tokens->tryKeyword('FAILED_LOGIN_ATTEMPTS')) {
            $type = AccountOptionType::FailedLoginAttempts;
            $value = $this->parseInteger();
        } elseif ($tokens->tryKeyword('PASSWORD_LOCK_TIME')) {
            $type = $tokens->tryKeyword('UNBOUNDED') ? AccountOptionType::PasswordLockTimeUnbounded : AccountOptionType::PasswordLockTime;
            $value = $type === AccountOptionType::PasswordLockTime ? $this->parseInteger() : null;
        } elseif ($tokens->tryKeyword('PASSWORD')) {
            [$type, $value] = $this->parsePasswordOption();
        } else {
            return null;
        }

        return $tokens->locate(new AccountOption($type, $value), $start);
    }

    /**
     * The rest of a password option after PASSWORD
     *
     * @return array{AccountOptionType, string|null}
     *
     * @throws SqlSyntaxException
     */
    private function parsePasswordOption(): array
    {
        $tokens = $this->tokens;

        switch ($tokens->expectAnyKeyword('EXPIRE', 'HISTORY', 'REUSE', 'REQUIRE')) {
            case 'EXPIRE':
                if ($tokens->tryKeyword('DEFAULT')) {
                    return [AccountOptionType::PasswordExpireDefault, null];
                }
                if ($tokens->tryKeyword('NEVER')) {
                    return [AccountOptionType::PasswordExpireNever, null];
                }
                if (!$tokens->tryKeyword('INTERVAL')) {
                    return [AccountOptionType::PasswordExpire, null];
                }
                $days = $this->parseInteger();
                $tokens->expectKeyword('DAY');

                return [AccountOptionType::PasswordExpireInterval, $days];

            case 'HISTORY':
                return $tokens->tryKeyword('DEFAULT') ? [AccountOptionType::PasswordHistoryDefault, null] : [AccountOptionType::PasswordHistory, $this->parseInteger()];

            case 'REUSE':
                $tokens->expectKeyword('INTERVAL');
                if ($tokens->tryKeyword('DEFAULT')) {
                    return [AccountOptionType::PasswordReuseIntervalDefault, null];
                }
                $days = $this->parseInteger();
                $tokens->expectKeyword('DAY');

                return [AccountOptionType::PasswordReuseInterval, $days];

            default:
                $tokens->expectKeyword('CURRENT');
                if ($tokens->tryKeyword('DEFAULT')) {
                    return [AccountOptionType::PasswordRequireCurrentDefault, null];
                }

                return $tokens->tryKeyword('OPTIONAL') ? [AccountOptionType::PasswordRequireCurrentOptional, null] : [AccountOptionType::PasswordRequireCurrent, null];
        }
    }

    /**
     * TEXT_STRING_hash: a string, or a hexadecimal number as written
     *
     * @throws SqlSyntaxException
     */
    private function parseAuthenticationString(string $what): AuthenticationString
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $isHexadecimal = $tokens->isType(TokenType::HexLiteral);
        $value = $isHexadecimal ? $tokens->next()->text : $tokens->expectString($what);

        return $tokens->locate(new AuthenticationString($value, $isHexadecimal), $start);
    }

    /**
     * real_ulong_num: a hexadecimal number or an integer up to 2^64 - 1
     *
     * @throws SqlSyntaxException
     */
    private function parseInteger(): string
    {
        $tokens = $this->tokens;
        if ($tokens->isType(TokenType::HexLiteral)) {
            return $tokens->next()->text;
        }

        return $this->parseIntegerUpTo(self::MAX_UNSIGNED_BIGINT, 'integer');
    }

    /**
     * NUM of the server grammar: an integer up to 2^31 - 1
     *
     * @throws SqlSyntaxException
     */
    private function parseFactorNumber(): string
    {
        return $this->parseIntegerUpTo(self::MAX_NUM, 'factor');
    }

    /**
     * @throws SqlSyntaxException
     */
    private function parseIntegerUpTo(
        string $max,
        string $what,
    ): string
    {
        $tokens = $this->tokens;
        $start = $tokens->getPosition();
        $text = $tokens->expectUnsignedInteger($what);
        $digits = ltrim($text, '0');
        if (strlen($digits) > strlen($max) || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            $tokens->rewind($start);

            throw $tokens->error("{$what} out of range");
        }

        return $text;
    }

}
