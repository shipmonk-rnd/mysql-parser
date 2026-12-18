<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `ADD n FACTOR ...`, `MODIFY n FACTOR ...` or `DROP n FACTOR` of ALTER USER
 *
 * @api
 */
final class FactorChange extends Node
{

    /**
     * @param string              $factor         number of the factor, as written
     * @param Authentication|null $authentication null for DROP
     */
    public function __construct(
        public readonly FactorAction $action,
        public readonly string $factor,
        public readonly ?Authentication $authentication,
    )
    {
    }

    /**
     * @return list<Authentication>
     */
    public function getChildren(): array
    {
        return self::collect($this->authentication);
    }

}
