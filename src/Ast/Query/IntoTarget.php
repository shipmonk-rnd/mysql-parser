<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Target of an INTO clause
 *
 * @api
 */
enum IntoTarget: string
{

    case Outfile = 'OUTFILE';
    case Dumpfile = 'DUMPFILE';
    /**
     * List of variables. The clause has no keyword for it.
     */
    case Variables = 'VARIABLES';

}
