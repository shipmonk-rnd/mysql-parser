<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW ENGINE {name | ALL} {LOGS | MUTEX | STATUS}`
 *
 * @api
 */
final class ShowEngineStatement extends ShowStatement
{

    /**
     * @param string|null $engine engine name as written; null for ALL
     */
    public function __construct(
        public readonly ?string $engine,
        public readonly EngineInformation $information,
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
