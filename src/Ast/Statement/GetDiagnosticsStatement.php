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
     *                                                               When it is null, each item is a StatementInformationItem. Otherwise, each item is a ConditionInformationItem.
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
