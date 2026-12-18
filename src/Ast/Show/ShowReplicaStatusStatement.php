<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW {REPLICA | SLAVE} STATUS [FOR CHANNEL 'channel']`
 *
 * @api
 */
final class ShowReplicaStatusStatement extends ShowStatement
{

    public function __construct(
        public readonly ?string $channel,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<never>
     */
    public function getChildren(): array
    {
        return [];
    }

}
