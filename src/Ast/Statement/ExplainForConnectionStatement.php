<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Expression\Literal;

/**
 * `{EXPLAIN | DESCRIBE | DESC} [ANALYZE] [FORMAT = name] FOR CONNECTION id`: the plan of the statement that another connection runs
 *
 * @api
 */
final class ExplainForConnectionStatement extends Statement
{

    /**
     * @param string|null $format     upper-case name after FORMAT =, e.g. `TREE`. The server rejects an unknown name with an error of its own.
     * @param Literal     $connection integer or hexadecimal connection id
     */
    public function __construct(
        public readonly bool $analyze,
        public readonly ?string $format,
        public readonly Literal $connection,
    )
    {
        parent::__construct(StatementKind::Explain);
    }

    /**
     * @return list<Literal>
     */
    public function getChildren(): array
    {
        return [$this->connection];
    }

}
