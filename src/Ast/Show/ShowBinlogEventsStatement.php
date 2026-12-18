<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Query\LimitClause;

/**
 * `SHOW BINLOG EVENTS [IN 'log'] [FROM position] [LIMIT ...]`
 *
 * @api
 */
final class ShowBinlogEventsStatement extends ShowStatement
{

    /**
     * @param numeric-string|null $position number as written
     */
    public function __construct(
        public readonly ?string $logName,
        public readonly ?string $position,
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
