<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * What SHOW ENGINE shows
 *
 * @api
 */
enum EngineInformation: string
{

    case Logs = 'LOGS';
    case Mutex = 'MUTEX';
    case Status = 'STATUS';

}
