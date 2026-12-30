<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `target = item` in GET DIAGNOSTICS, e.g. `@n = NUMBER` or `msg = MESSAGE_TEXT`
 *
 * @api
 */
final class DiagnosticsAssignment extends Node
{

    /**
     * @param UserVariable|Identifier $target user variable, or variable of a stored program
     */
    public function __construct(
        public readonly UserVariable|Identifier $target,
        public readonly StatementInformationItem|ConditionInformationItem $item,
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
