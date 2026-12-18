<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Kind of a window frame bound
 *
 * @api
 */
enum WindowFrameBoundType: string
{

    case CurrentRow = 'CURRENT ROW';
    case UnboundedPreceding = 'UNBOUNDED PRECEDING';
    case UnboundedFollowing = 'UNBOUNDED FOLLOWING';
    case Preceding = 'PRECEDING';
    case Following = 'FOLLOWING';

}
