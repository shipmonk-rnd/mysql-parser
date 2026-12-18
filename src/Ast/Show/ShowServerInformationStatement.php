<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * `SHOW {BINARY LOGS | ENGINES | MASTER STATUS | PLUGINS | PRIVILEGES | PROFILES | REPLICAS}` and their synonyms
 *
 * @api
 */
final class ShowServerInformationStatement extends ShowStatement
{

    public function __construct(
        public readonly ServerInformation $information,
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
