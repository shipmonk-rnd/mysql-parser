<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `target = item` in GET DIAGNOSTICS
 *
 * @api
 */
abstract class DiagnosticsAssignment extends Node
{

    /**
     * @param UserVariable|Identifier $target user variable, or variable of a stored program
     */
    public function __construct(
        public readonly UserVariable|Identifier $target,
    )
    {
    }

    /**
     * @return list<UserVariable|Identifier>
     */
    public function getChildren(): array
    {
        return [$this->target];
    }

}
