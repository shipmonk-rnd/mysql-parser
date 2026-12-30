<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;

/**
 * `target = item` in GET DIAGNOSTICS CONDITION, e.g. `msg = MESSAGE_TEXT`
 *
 * @api
 */
final class ConditionInformationAssignment extends DiagnosticsAssignment
{

    public function __construct(
        UserVariable|Identifier $target,
        public readonly ConditionInformationItem $item,
    )
    {
        parent::__construct($target);
    }

}
