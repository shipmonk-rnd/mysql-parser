<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\StoredProgram\NamedCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\SqlStateCondition;

/**
 * `SIGNAL condition [SET item = value, ...]`
 *
 * @api
 */
final class SignalStatement extends Statement
{

    /**
     * @param list<SignalInformation> $information empty without SET
     */
    public function __construct(
        public readonly SqlStateCondition|NamedCondition $condition,
        public readonly array $information,
    )
    {
        parent::__construct(StatementKind::Signal);
    }

    /**
     * @return list<SqlStateCondition|NamedCondition|SignalInformation>
     */
    public function getChildren(): array
    {
        return [$this->condition, ...$this->information];
    }

}
