<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

/**
 * `DECLARE name CONDITION FOR condition`
 *
 * @api
 */
final class ConditionDeclaration extends Declaration
{

    public function __construct(
        public readonly string $name,
        public readonly SqlStateCondition|ErrorCodeCondition $condition,
    )
    {
    }

    /**
     * @return list<SqlStateCondition|ErrorCodeCondition>
     */
    public function getChildren(): array
    {
        return [$this->condition];
    }

}
