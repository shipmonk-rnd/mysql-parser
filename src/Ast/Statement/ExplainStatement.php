<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * `{EXPLAIN | DESCRIBE | DESC} [ANALYZE] [FORMAT = name] statement`: the execution plan of a statement.
 * The description of a table (`DESCRIBE t`) and `EXPLAIN FOR CONNECTION` are a GenericStatement.
 *
 * @api
 */
final class ExplainStatement extends Statement
{

    /**
     * @param string|null $format name after FORMAT =, as written, e.g. `TREE`
     */
    public function __construct(
        public readonly bool $analyze,
        public readonly ?string $format,
        public readonly SelectStatement|InsertStatement|UpdateStatement|DeleteStatement $statement,
    )
    {
        parent::__construct(StatementKind::Explain);
    }

    /**
     * @return list<SelectStatement|InsertStatement|UpdateStatement|DeleteStatement>
     */
    public function getChildren(): array
    {
        return [$this->statement];
    }

}
