<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Account;

/**
 * `SHOW CREATE USER account`
 *
 * @api
 */
final class ShowCreateUserStatement extends ShowStatement
{

    public function __construct(
        public readonly Account $account,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<Account>
     */
    public function getChildren(): array
    {
        return [$this->account];
    }

}
