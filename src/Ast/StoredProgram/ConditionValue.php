<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * Error, warning or other condition that a HandlerDeclaration, a ConditionDeclaration, SIGNAL or RESIGNAL refers to
 *
 * @api
 */
abstract class ConditionValue extends Node
{

    public function getChildren(): array
    {
        return [];
    }

}
