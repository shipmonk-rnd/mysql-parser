<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

use ShipMonk\MySqlParser\Ast\Statement\Statement;

/**
 * `DECLARE action HANDLER FOR condition, ... statement`
 *
 * @api
 */
final class HandlerDeclaration extends Declaration
{

    /**
     * @param non-empty-list<ConditionValue> $conditions
     * @param Statement                      $statement  the server runs it for each of the conditions
     */
    public function __construct(
        public readonly HandlerAction $action,
        public readonly array $conditions,
        public readonly Statement $statement,
    )
    {
    }

    /**
     * @return list<ConditionValue|Statement>
     */
    public function getChildren(): array
    {
        return [...$this->conditions, $this->statement];
    }

}
