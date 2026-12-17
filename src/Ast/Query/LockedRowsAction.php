<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * What a locking query does with rows that another transaction locked
 *
 * @api
 */
enum LockedRowsAction: string
{

    case Nowait = 'NOWAIT';
    case SkipLocked = 'SKIP LOCKED';

}
