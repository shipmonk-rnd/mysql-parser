<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * `{EXPLAIN | DESCRIBE | DESC} [ANALYZE] [FORMAT = name] statement`: the execution plan of a statement.
 * `EXPLAIN FOR CONNECTION` is an ExplainForConnectionStatement. The description of a table (`DESCRIBE t`) is a GenericStatement of the kind Describe.
 *
 * @api
 */
final class ExplainStatement extends Statement
{

    /**
     * @param string|null $format upper-case name after FORMAT =, e.g. `TREE`. The server rejects an unknown name with an error of its own.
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
