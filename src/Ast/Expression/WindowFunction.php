<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Function that needs a window
 *
 * @api
 */
enum WindowFunction: string
{

    case CumeDist = 'CUME_DIST';
    case DenseRank = 'DENSE_RANK';
    case FirstValue = 'FIRST_VALUE';
    case Lag = 'LAG';
    case LastValue = 'LAST_VALUE';
    case Lead = 'LEAD';
    case NthValue = 'NTH_VALUE';
    case Ntile = 'NTILE';
    case PercentRank = 'PERCENT_RANK';
    case Rank = 'RANK';
    case RowNumber = 'ROW_NUMBER';

}
