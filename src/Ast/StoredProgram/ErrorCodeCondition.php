<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

/**
 * Code of a MySQL error, e.g. `1062`
 *
 * @api
 */
final class ErrorCodeCondition extends ConditionValue
{

    /**
     * @param numeric-string $code integer as written
     */
    public function __construct(
        public readonly string $code,
    )
    {
    }

}
