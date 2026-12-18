<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Value of the EXCLUDE clause of a window frame
 *
 * @api
 */
enum WindowFrameExclusion: string
{

    case CurrentRow = 'CURRENT ROW';
    case Group = 'GROUP';
    case Ties = 'TIES';
    case NoOthers = 'NO OTHERS';

}
