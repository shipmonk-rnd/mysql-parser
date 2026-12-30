<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;

/**
 * `target = item` in GET DIAGNOSTICS, e.g. `@n = NUMBER`
 *
 * @api
 */
final class StatementInformationAssignment extends DiagnosticsAssignment
{

    public function __construct(
        UserVariable|Identifier $target,
        public readonly StatementInformationItem $item,
    )
    {
        parent::__construct($target);
    }

}
