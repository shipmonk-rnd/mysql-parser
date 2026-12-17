<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Option after SELECT
 *
 * @api
 */
enum SelectOption: string
{

    case All = 'ALL';
    /**
     * `DISTINCT` or `DISTINCTROW`
     */
    case Distinct = 'DISTINCT';

    case HighPriority = 'HIGH_PRIORITY';
    case StraightJoin = 'STRAIGHT_JOIN';
    case SqlSmallResult = 'SQL_SMALL_RESULT';
    case SqlBigResult = 'SQL_BIG_RESULT';
    case SqlBufferResult = 'SQL_BUFFER_RESULT';
    case SqlCalcFoundRows = 'SQL_CALC_FOUND_ROWS';
    case SqlNoCache = 'SQL_NO_CACHE';

}
