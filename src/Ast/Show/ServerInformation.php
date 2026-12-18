<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * What ShowServerInformationStatement shows
 *
 * @api
 */
enum ServerInformation: string
{

    /**
     * `BINARY LOGS` or `MASTER LOGS`
     */
    case BinaryLogs = 'BINARY LOGS';

    /**
     * `ENGINES` or `STORAGE ENGINES`
     */
    case Engines = 'ENGINES';

    case MasterStatus = 'MASTER STATUS';
    case Plugins = 'PLUGINS';
    case Privileges = 'PRIVILEGES';
    case Profiles = 'PROFILES';
    /**
     * `REPLICAS` or `SLAVE HOSTS`
     */
    case Replicas = 'REPLICAS';

}
