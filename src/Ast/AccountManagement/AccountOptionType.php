<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Password or lock option of CREATE USER and ALTER USER. The cases with a number keep it in AccountOption::$value.
 *
 * @api
 */
enum AccountOptionType: string
{

    case AccountLock = 'ACCOUNT LOCK';
    case AccountUnlock = 'ACCOUNT UNLOCK';
    case PasswordExpire = 'PASSWORD EXPIRE';
    case PasswordExpireDefault = 'PASSWORD EXPIRE DEFAULT';
    case PasswordExpireNever = 'PASSWORD EXPIRE NEVER';
    /**
     * `PASSWORD EXPIRE INTERVAL n DAY`: the value is the number of days
     */
    case PasswordExpireInterval = 'PASSWORD EXPIRE INTERVAL';

    /**
     * `PASSWORD HISTORY n`: the value is the number of passwords
     */
    case PasswordHistory = 'PASSWORD HISTORY';

    case PasswordHistoryDefault = 'PASSWORD HISTORY DEFAULT';
    /**
     * `PASSWORD REUSE INTERVAL n DAY`: the value is the number of days
     */
    case PasswordReuseInterval = 'PASSWORD REUSE INTERVAL';

    case PasswordReuseIntervalDefault = 'PASSWORD REUSE INTERVAL DEFAULT';
    case PasswordRequireCurrent = 'PASSWORD REQUIRE CURRENT';
    case PasswordRequireCurrentDefault = 'PASSWORD REQUIRE CURRENT DEFAULT';
    case PasswordRequireCurrentOptional = 'PASSWORD REQUIRE CURRENT OPTIONAL';
    /**
     * `FAILED_LOGIN_ATTEMPTS n`: the value is the number of attempts
     */
    case FailedLoginAttempts = 'FAILED_LOGIN_ATTEMPTS';

    /**
     * `PASSWORD_LOCK_TIME n`: the value is the number of days
     */
    case PasswordLockTime = 'PASSWORD_LOCK_TIME';

    case PasswordLockTimeUnbounded = 'PASSWORD_LOCK_TIME UNBOUNDED';

}
