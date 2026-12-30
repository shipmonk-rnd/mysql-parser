<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * `GET [CURRENT | STACKED] DIAGNOSTICS target = item, ...`
 *
 * @api
 */
final class GetStatementInformationStatement extends GetDiagnosticsStatement
{

    /**
     * @param non-empty-list<StatementInformationAssignment> $assignments
     */
    public function __construct(
        DiagnosticsArea $area,
        public readonly array $assignments,
    )
    {
        parent::__construct($area);
    }

    /**
     * @return list<StatementInformationAssignment>
     */
    public function getChildren(): array
    {
        return $this->assignments;
    }

}
