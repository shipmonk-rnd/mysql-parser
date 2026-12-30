<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

/**
 * Name of a condition from a ConditionDeclaration
 *
 * @api
 */
final class NamedCondition extends ConditionValue
{

    public function __construct(
        public readonly string $name,
    )
    {
    }

}
