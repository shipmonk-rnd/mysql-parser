<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\SystemVariable;
use ShipMonk\MySqlParser\Ast\Expression\UserVariable;

/**
 * `GET [CURRENT | STACKED] DIAGNOSTICS CONDITION number target = item, ...`
 *
 * @api
 */
final class GetConditionInformationStatement extends GetDiagnosticsStatement
{

    /**
     * @param Literal|Identifier|UserVariable|SystemVariable $conditionNumber an Identifier is a variable of a stored program
     * @param non-empty-list<ConditionInformationAssignment> $assignments
     */
    public function __construct(
        DiagnosticsArea $area,
        public readonly Literal|Identifier|UserVariable|SystemVariable $conditionNumber,
        public readonly array $assignments,
    )
    {
        parent::__construct($area);
    }

    /**
     * @return list<Literal|Identifier|UserVariable|SystemVariable|ConditionInformationAssignment>
     */
    public function getChildren(): array
    {
        return [$this->conditionNumber, ...$this->assignments];
    }

}
