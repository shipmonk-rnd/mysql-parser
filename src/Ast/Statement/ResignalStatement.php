<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\StoredProgram\NamedCondition;
use ShipMonk\MySqlParser\Ast\StoredProgram\SqlStateCondition;

/**
 * `RESIGNAL [condition] [SET item = value, ...]`
 *
 * @api
 */
final class ResignalStatement extends Statement
{

    /**
     * @param SqlStateCondition|NamedCondition|null $condition   null keeps the condition that the handler caught
     * @param list<SignalAssignment>                $assignments empty without SET
     */
    public function __construct(
        public readonly SqlStateCondition|NamedCondition|null $condition,
        public readonly array $assignments,
    )
    {
        parent::__construct(StatementKind::Resignal);
    }

    /**
     * @return list<SqlStateCondition|NamedCondition|SignalAssignment>
     */
    public function getChildren(): array
    {
        return self::collect($this->condition, $this->assignments);
    }

}
