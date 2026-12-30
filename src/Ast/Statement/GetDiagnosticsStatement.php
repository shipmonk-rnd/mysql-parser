<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `GET [CURRENT | STACKED] DIAGNOSTICS [CONDITION number] target = item, ...`
 *
 * @api
 */
final class GetDiagnosticsStatement extends Statement
{

    /**
     * @param Expression|null                       $conditionNumber literal, NULL literal, variable, or name of a variable of a stored program.
     *                                                               Without CONDITION it is null, and the items are only NUMBER and ROW_COUNT.
     * @param non-empty-list<DiagnosticsAssignment> $assignments
     */
    public function __construct(
        public readonly DiagnosticsArea $area,
        public readonly ?Expression $conditionNumber,
        public readonly array $assignments,
    )
    {
        parent::__construct(StatementKind::GetDiagnostics);
    }

    /**
     * @return list<Expression|DiagnosticsAssignment>
     */
    public function getChildren(): array
    {
        return self::collect($this->conditionNumber, $this->assignments);
    }

}
