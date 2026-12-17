<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * Option after INSERT, REPLACE, UPDATE or DELETE. Each statement accepts only some of them.
 *
 * @api
 */
enum DmlOption: string
{

    case LowPriority = 'LOW_PRIORITY';
    case HighPriority = 'HIGH_PRIORITY';
    case Delayed = 'DELAYED';
    case Quick = 'QUICK';
    case Ignore = 'IGNORE';

}
