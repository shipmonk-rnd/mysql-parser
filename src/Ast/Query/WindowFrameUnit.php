<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Unit of a window frame
 *
 * @api
 */
enum WindowFrameUnit: string
{

    case Rows = 'ROWS';
    case Range = 'RANGE';
    case Groups = 'GROUPS';

}
