<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

/**
 * `name[@host]`, e.g. `'app'@'%'` or `root@localhost`
 *
 * @api
 */
final class AccountName extends Account
{

    /**
     * @param string      $user user name, without quotes
     * @param string|null $host host name as written, without quotes. Null when not given: the server then uses `%`.
     *                          Empty for `name@` and `name@''`. The server stores a host in lower case.
     */
    public function __construct(
        public readonly string $user,
        public readonly ?string $host,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
