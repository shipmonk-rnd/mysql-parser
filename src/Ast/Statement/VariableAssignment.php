<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `target = value` in SET
 *
 * @api
 */
final class VariableAssignment extends Node
{

    /**
     * @param UserVariable|SystemVariable|Identifier $target Identifier for a name without a scope: a variable of a stored program,
     *                                                       `NEW.column` in a trigger, or a system variable of the default scope
     * @param Expression                             $value  DEFAULT is a DefaultKeyword. ON, ALL, BINARY, ROW and SYSTEM are a string Literal, as on the server.
     *                                                       A word like OFF is an Identifier; the server reads it as the name of a value.
     */
    public function __construct(
        public readonly UserVariable|SystemVariable|Identifier $target,
        public readonly Expression $value,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->target, $this->value];
    }

}
