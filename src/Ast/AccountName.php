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
     * @param string|null $host host name, without quotes; null when not given, empty for `name@`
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
