<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `item = value` after SET in SIGNAL and RESIGNAL, e.g. `MESSAGE_TEXT = 'failed'`
 *
 * @api
 */
final class SignalInformation extends Node
{

    /**
     * @param Expression $value literal, NULL literal, variable, or name of a variable of a stored program
     */
    public function __construct(
        public readonly ConditionInformationItem $item,
        public readonly Expression $value,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->value];
    }

}
