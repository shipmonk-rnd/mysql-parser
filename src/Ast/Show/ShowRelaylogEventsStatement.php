<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Query\LimitClause;

/**
 * `SHOW RELAYLOG EVENTS [IN 'log'] [FROM position] [LIMIT ...] [FOR CHANNEL 'channel']`
 *
 * @api
 */
final class ShowRelaylogEventsStatement extends ShowStatement
{

    /**
     * @param numeric-string|null $position number as written
     */
    public function __construct(
        public readonly ?string $logName,
        public readonly ?string $position,
        public readonly ?LimitClause $limit,
        public readonly ?string $channel,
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
