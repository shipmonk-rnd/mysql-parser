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
     * @param int $code the value that the server uses: `01062`, `0x426` and `1062.5` are also 1062.
     *                  The server keeps only the low 32 bits of a larger number, but the parser does not cut it.
     */
    public function __construct(
        public readonly int $code,
    )
    {
    }

}
