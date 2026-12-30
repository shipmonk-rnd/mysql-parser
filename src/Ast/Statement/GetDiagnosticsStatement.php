<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * GET DIAGNOSTICS: GetStatementInformationStatement or GetConditionInformationStatement
 *
 * @api
 */
abstract class GetDiagnosticsStatement extends Statement
{

    public function __construct(
        public readonly DiagnosticsArea $area,
    )
    {
        parent::__construct(StatementKind::GetDiagnostics);
    }

}
