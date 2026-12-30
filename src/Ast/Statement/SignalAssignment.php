<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `item = value` after SET in SIGNAL and RESIGNAL, e.g. `MESSAGE_TEXT = 'failed'`
 *
 * @api
 */
final class SignalAssignment extends Node
{

    /**
     * @param Literal|Identifier|UserVariable|SystemVariable $value an Identifier is a variable of a stored program
     */
    public function __construct(
        public readonly SignalInformationItem $item,
        public readonly Literal|Identifier|UserVariable|SystemVariable $value,
    )
    {
    }

    /**
     * @return list<Literal|Identifier|UserVariable|SystemVariable>
     */
    public function getChildren(): array
    {
        return [$this->value];
    }

}
