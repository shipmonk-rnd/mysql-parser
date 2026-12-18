<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Query\LimitClause;

/**
 * `SHOW {WARNINGS | ERRORS} [LIMIT ...]`
 *
 * @api
 */
final class ShowDiagnosticsStatement extends ShowStatement
{

    public function __construct(
        public readonly DiagnosticsType $type,
        public readonly ?LimitClause $limit,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<LimitClause>
     */
    public function getChildren(): array
    {
        return self::collect($this->limit);
    }

}
