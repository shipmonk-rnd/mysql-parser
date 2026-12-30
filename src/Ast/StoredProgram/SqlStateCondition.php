<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

/**
 * `SQLSTATE [VALUE] 'state'`
 *
 * @api
 */
final class SqlStateCondition extends ConditionValue
{

    public function __construct(
        public readonly string $sqlState,
    )
    {
    }

}
