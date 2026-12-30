<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Account;
use ShipMonk\MySqlParser\Ast\AccountManagement\AccountOption;
use ShipMonk\MySqlParser\Ast\AccountManagement\AccountOptionType;
use ShipMonk\MySqlParser\Ast\AccountManagement\AllPrivileges;
use ShipMonk\MySqlParser\Ast\AccountManagement\AllRoles;
use ShipMonk\MySqlParser\Ast\AccountManagement\AlterUserDefaultRoleStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\AlterUserRegistrationStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\AlterUserStatement;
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
use ShipMonk\MySqlParser\Ast\AccountManagement\GrantPrivilegesStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\GrantProxyStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\GrantRolesStatement;
use ShipMonk\MySqlParser\Ast\AccountManagement\NamedRoles;
use ShipMonk\MySqlParser\Ast\AccountManagement\NoRoles;
use ShipMonk\MySqlParser\Ast\AccountManagement\ObjectPrivilegeLevel;
use ShipMonk\MySqlParser\Ast\AccountManagement\Password;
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
use ShipMonk\MySqlParser\Ast\AccountManagement\UserAttributeType;
use ShipMonk\MySqlParser\Ast\AccountName;
use ShipMonk\MySqlParser\Ast\CurrentUserAccount;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Statement\StatementKind;
use ShipMonk\MySqlParser\Ast\Statement\VariableAssignment;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;

final class AccountManagementTest extends TestCase
{

    public function testGrantPrivileges(): void
    {
        $statement = TestParser::create()->parseSingleStatement("GRANT SELECT (a, b), BACKUP_ADMIN, CREATE VIEW ON TABLE db.t TO u, 'v'@'%' WITH GRANT OPTION AS root WITH ROLE ALL EXCEPT r1");

        self::assertInstanceOf(GrantPrivilegesStatement::class, $statement);
        self::assertSame(StatementKind::UserManagement, $statement->kind);
        self::assertIsArray($statement->privileges);
        [$select, $backupAdmin, $createView] = $statement->privileges;
        self::assertInstanceOf(StaticPrivilege::class, $select);
        self::assertSame(PrivilegeType::Select, $select->type);
        self::assertSame(['a', 'b'], $select->columns);
        self::assertSame('SELECT (a, b)', $select->getSql());
        self::assertInstanceOf(DynamicPrivilege::class, $backupAdmin);
        self::assertSame('BACKUP_ADMIN', $backupAdmin->name);
        self::assertSame('BACKUP_ADMIN', $backupAdmin->getSql());
        self::assertInstanceOf(StaticPrivilege::class, $createView);
        self::assertSame(PrivilegeType::CreateView, $createView->type);

        self::assertSame(PrivilegeObjectType::Table, $statement->objectType);
        self::assertInstanceOf(ObjectPrivilegeLevel::class, $statement->level);
        self::assertSame('db.t', $statement->level->object->getFullName());
        self::assertSame(['u', 'v'], array_map(static fn (Account $user): string => $user instanceof AccountName ? $user->user : '', $statement->to));
        self::assertTrue($statement->withGrantOption);
        self::assertNotNull($statement->as);
        self::assertInstanceOf(AllRoles::class, $statement->as->roles);
        self::assertSame('r1', $statement->as->roles->except[0]->user);
    }

    public function testPrivilegeLevels(): void
    {
        $parser = TestParser::create();

        $global = $parser->parseSingleStatement('GRANT ALL PRIVILEGES ON * . * TO u');
        self::assertInstanceOf(GrantPrivilegesStatement::class, $global);
        self::assertInstanceOf(AllPrivileges::class, $global->privileges);
        self::assertInstanceOf(GlobalPrivilegeLevel::class, $global->level);
        self::assertNull($global->objectType);
        self::assertNull($global->as);

        $schema = $parser->parseSingleStatement('GRANT SELECT ON db.* TO u');
        self::assertInstanceOf(GrantPrivilegesStatement::class, $schema);
        self::assertInstanceOf(SchemaPrivilegeLevel::class, $schema->level);
        self::assertSame('db', $schema->level->schema);

        $current = $parser->parseSingleStatement('GRANT SELECT ON * TO u');
        self::assertInstanceOf(GrantPrivilegesStatement::class, $current);
        self::assertInstanceOf(SchemaPrivilegeLevel::class, $current->level);
        self::assertNull($current->level->schema);

        $routine = $parser->parseSingleStatement('GRANT EXECUTE ON PROCEDURE p TO u');
        self::assertInstanceOf(GrantPrivilegesStatement::class, $routine);
        self::assertSame(PrivilegeObjectType::Procedure, $routine->objectType);
        self::assertInstanceOf(ObjectPrivilegeLevel::class, $routine->level);
        self::assertSame('p', $routine->level->object->getFullName());
    }

    public function testGrantRolesAndProxy(): void
    {
        $parser = TestParser::create();

        $roles = $parser->parseSingleStatement("GRANT r1, 'r2'@h, `usage` TO u WITH ADMIN OPTION");
        self::assertInstanceOf(GrantRolesStatement::class, $roles);
        self::assertSame([['r1', null], ['r2', 'h'], ['usage', null]], array_map(static fn (AccountName $role): array => [$role->user, $role->host], $roles->roles));
        self::assertTrue($roles->withAdminOption);

        $proxy = $parser->parseSingleStatement('GRANT PROXY ON a@h TO b WITH GRANT OPTION');
        self::assertInstanceOf(GrantProxyStatement::class, $proxy);
        self::assertInstanceOf(AccountName::class, $proxy->proxiedUser);
        self::assertSame('h', $proxy->proxiedUser->host);
        self::assertTrue($proxy->withGrantOption);
    }

    public function testRevoke(): void
    {
        $parser = TestParser::create();

        $privileges = $parser->parseSingleStatement('REVOKE IF EXISTS SELECT, ROLE_ADMIN ON *.* FROM u IGNORE UNKNOWN USER');
        self::assertInstanceOf(RevokePrivilegesStatement::class, $privileges);
        self::assertTrue($privileges->ifExists);
        self::assertTrue($privileges->ignoreUnknownUser);
        self::assertIsArray($privileges->privileges);
        self::assertInstanceOf(DynamicPrivilege::class, $privileges->privileges[1]);

        $all = $parser->parseSingleStatement('REVOKE ALL, GRANT OPTION FROM u');
        self::assertInstanceOf(RevokeAllStatement::class, $all);
        self::assertFalse($all->ifExists);

        $roles = $parser->parseSingleStatement('REVOKE r1 FROM u');
        self::assertInstanceOf(RevokeRolesStatement::class, $roles);
        self::assertSame('r1', $roles->roles[0]->user);

        $proxy = $parser->parseSingleStatement('REVOKE PROXY ON a FROM b');
        self::assertInstanceOf(RevokeProxyStatement::class, $proxy);
    }

    public function testCreateUser(): void
    {
        $statement = TestParser::create()->parseSingleStatement(
            "CREATE USER IF NOT EXISTS u IDENTIFIED BY 'x' AND IDENTIFIED WITH p, v IDENTIFIED WITH q AS 0x41 DEFAULT ROLE r1 "
            . "REQUIRE SUBJECT 's' AND CIPHER 'c' WITH MAX_USER_CONNECTIONS 2 PASSWORD HISTORY 5 ACCOUNT LOCK COMMENT 'note'",
        );

        self::assertInstanceOf(CreateUserStatement::class, $statement);
        self::assertTrue($statement->ifNotExists);
        [$u, $v] = $statement->users;
        self::assertNotNull($u->authentication);
        self::assertNull($u->authentication->plugin);
        self::assertInstanceOf(Password::class, $u->authentication->credential);
        self::assertSame('x', $u->authentication->credential->value);
        self::assertCount(1, $u->additionalFactors);
        self::assertSame('p', $u->additionalFactors[0]->plugin);
        self::assertNull($u->additionalFactors[0]->credential);
        self::assertNotNull($v->authentication);
        self::assertInstanceOf(AuthenticationString::class, $v->authentication->credential);
        self::assertSame('0x41', $v->authentication->credential->value);
        self::assertTrue($v->authentication->credential->isHexadecimal);

        self::assertSame('r1', $statement->defaultRoles[0]->user);
        self::assertIsArray($statement->tlsRequirement);
        self::assertSame(
            [[TlsAttributeType::Subject, 's'], [TlsAttributeType::Cipher, 'c']],
            array_map(static fn (TlsAttribute $attribute): array => [$attribute->type, $attribute->value], $statement->tlsRequirement),
        );
        self::assertSame([[ResourceLimitType::MaxUserConnections, '2']], array_map(static fn (ResourceLimit $limit): array => [$limit->type, $limit->count], $statement->resourceLimits));
        self::assertSame(
            [[AccountOptionType::PasswordHistory, '5'], [AccountOptionType::AccountLock, null]],
            array_map(static fn (AccountOption $option): array => [$option->type, $option->value], $statement->accountOptions),
        );
        self::assertNotNull($statement->attribute);
        self::assertSame(UserAttributeType::Comment, $statement->attribute->type);
        self::assertSame('note', $statement->attribute->value);
    }

    public function testCreateUserInitialAuthenticationAndTlsKeyword(): void
    {
        $statement = TestParser::create()->parseSingleStatement('CREATE USER u IDENTIFIED WITH p INITIAL AUTHENTICATION IDENTIFIED BY RANDOM PASSWORD REQUIRE SSL');

        self::assertInstanceOf(CreateUserStatement::class, $statement);
        self::assertNotNull($statement->users[0]->initialAuthentication);
        self::assertInstanceOf(RandomPassword::class, $statement->users[0]->initialAuthentication->credential);
        self::assertSame(TlsRequirementType::Ssl, $statement->tlsRequirement);
    }

    public function testAlterUser(): void
    {
        $parser = TestParser::create();

        $statement = $parser->parseSingleStatement("ALTER USER u IDENTIFIED BY 'x' REPLACE 'y' RETAIN CURRENT PASSWORD, v DISCARD OLD PASSWORD, w DROP 2 FACTOR DROP 3 FACTOR, z");
        self::assertInstanceOf(AlterUserStatement::class, $statement);
        [$u, $v, $w, $z] = $statement->users;
        self::assertInstanceOf(AuthenticationChange::class, $u->change);
        self::assertNotNull($u->change->replace);
        self::assertSame('y', $u->change->replace->value);
        self::assertTrue($u->change->retainCurrentPassword);
        self::assertInstanceOf(DiscardOldPassword::class, $v->change);
        self::assertIsArray($w->change);
        self::assertSame(
            [[FactorAction::Drop, '2'], [FactorAction::Drop, '3']],
            array_map(static fn (FactorChange $change): array => [$change->action, $change->factor], $w->change),
        );
        self::assertSame('DROP 3 FACTOR', $w->change[1]->getSql());
        self::assertNull($z->change);

        $current = $parser->parseSingleStatement("ALTER USER USER() IDENTIFIED BY 'x'");
        self::assertInstanceOf(AlterUserStatement::class, $current);
        self::assertInstanceOf(CurrentUserAccount::class, $current->users[0]->user);

        $defaultRole = $parser->parseSingleStatement('ALTER USER IF EXISTS u DEFAULT ROLE NONE');
        self::assertInstanceOf(AlterUserDefaultRoleStatement::class, $defaultRole);
        self::assertTrue($defaultRole->ifExists);
        self::assertInstanceOf(NoRoles::class, $defaultRole->roles);

        $registration = $parser->parseSingleStatement("ALTER USER u 2 FACTOR FINISH REGISTRATION SET CHALLENGE_RESPONSE AS 'x'");
        self::assertInstanceOf(AlterUserRegistrationStatement::class, $registration);
        self::assertSame('2', $registration->factor);
        self::assertSame(FactorRegistrationAction::FinishRegistration, $registration->action);
        self::assertNotNull($registration->challengeResponse);
        self::assertSame('x', $registration->challengeResponse->value);
        self::assertFalse($registration->challengeResponse->isHexadecimal);
    }

    public function testChallengeResponseKeepsStringAndHexadecimalApart(): void
    {
        $parser = TestParser::create();
        $responses = [];
        foreach (["'0x41'", '0x41'] as $value) {
            $statement = $parser->parseSingleStatement("ALTER USER u 2 FACTOR FINISH REGISTRATION SET CHALLENGE_RESPONSE AS {$value}");
            self::assertInstanceOf(AlterUserRegistrationStatement::class, $statement);
            $response = $statement->challengeResponse;
            self::assertNotNull($response);
            self::assertSame([$response], $statement->find(AuthenticationString::class));
            self::assertSame($value, $response->getSql());
            $responses[] = [$response->value, $response->isHexadecimal];
        }

        self::assertSame([['0x41', false], ['0x41', true]], $responses);
    }

    public function testSetOfVariableNamedRoleIsAssignment(): void
    {
        $parser = TestParser::create();

        foreach (['SET role = role + 1', 'SET role := 1', 'SET role.x = 1'] as $sql) {
            $statement = $parser->parseSingleStatement("CREATE PROCEDURE p(role INT) {$sql}");
            self::assertCount(1, $statement->find(VariableAssignment::class), $sql);
            self::assertCount(0, $statement->find(SetRoleStatement::class), $sql);
        }

        self::assertInstanceOf(SetRoleStatement::class, $parser->parseSingleStatement('SET ROLE role'));
    }

    public function testDropRenameAndRoles(): void
    {
        $parser = TestParser::create();

        $drop = $parser->parseSingleStatement('DROP USER IF EXISTS u, CURRENT_USER');
        self::assertInstanceOf(DropUserStatement::class, $drop);
        self::assertInstanceOf(CurrentUserAccount::class, $drop->users[1]);

        $rename = $parser->parseSingleStatement('RENAME USER a TO b@h');
        self::assertInstanceOf(RenameUserStatement::class, $rename);
        self::assertSame('a TO b@h', $rename->renames[0]->getSql());

        $createRole = $parser->parseSingleStatement("CREATE ROLE IF NOT EXISTS 'none'");
        self::assertInstanceOf(CreateRoleStatement::class, $createRole);
        self::assertSame('none', $createRole->roles[0]->user);

        $dropRole = $parser->parseSingleStatement('DROP ROLE r1');
        self::assertInstanceOf(DropRoleStatement::class, $dropRole);
    }

    public function testSetPasswordAndRoles(): void
    {
        $parser = TestParser::create();

        $password = $parser->parseSingleStatement("SET PASSWORD FOR u TO RANDOM REPLACE 'y'");
        self::assertInstanceOf(SetPasswordStatement::class, $password);
        self::assertSame(StatementKind::Set, $password->kind);
        self::assertInstanceOf(RandomPassword::class, $password->password);
        self::assertNotNull($password->replace);

        $own = $parser->parseSingleStatement("SET PASSWORD = 'x'");
        self::assertInstanceOf(SetPasswordStatement::class, $own);
        self::assertNull($own->user);

        $role = $parser->parseSingleStatement('SET ROLE DEFAULT');
        self::assertInstanceOf(SetRoleStatement::class, $role);
        self::assertInstanceOf(DefaultRoles::class, $role->roles);

        $defaultRole = $parser->parseSingleStatement('SET DEFAULT ROLE r1, r2 TO u');
        self::assertInstanceOf(SetDefaultRoleStatement::class, $defaultRole);
        self::assertInstanceOf(NamedRoles::class, $defaultRole->roles);
        self::assertCount(2, $defaultRole->roles->roles);
        self::assertSame('u', $defaultRole->to[0]->user);
    }

    public function testPlaceholdersAreNotAccepted(): void
    {
        $this->expectException(SqlSyntaxException::class);

        TestParser::create()->parseSingleStatement('SET PASSWORD = ?');
    }

    public function testFindReachesAccounts(): void
    {
        $statement = TestParser::create()->parseSingleStatement('GRANT SELECT ON *.* TO u AS root WITH ROLE r1');

        self::assertCount(3, $statement->find(AccountName::class));
        self::assertSame([], $statement->find(Placeholder::class));
    }

}
