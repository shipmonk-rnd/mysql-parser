<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Expression\VariableScope;

/**
 * `SHOW [GLOBAL | SESSION | LOCAL] VARIABLES [LIKE ... | WHERE ...]`
 *
 * @api
 */
final class ShowVariablesStatement extends ShowStatement
{

    /**
     * @param VariableScope|null $scope Global or Session; null when not given, which the server reads as Session
     */
    public function __construct(
        public readonly ?VariableScope $scope,
        public readonly ?ShowFilter $filter,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<ShowFilter>
     */
    public function getChildren(): array
    {
        return self::collect($this->filter);
    }

}
