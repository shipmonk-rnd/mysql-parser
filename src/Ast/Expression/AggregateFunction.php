<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Aggregate function of PlainAggregateFunctionCall. GROUP_CONCAT has the class GroupConcatExpression.
 *
 * @api
 */
enum AggregateFunction: string
{

    case Avg = 'AVG';
    case BitAnd = 'BIT_AND';
    case BitOr = 'BIT_OR';
    case BitXor = 'BIT_XOR';
    case Count = 'COUNT';
    case JsonArrayAgg = 'JSON_ARRAYAGG';
    case JsonObjectAgg = 'JSON_OBJECTAGG';
    case Max = 'MAX';
    case Min = 'MIN';
    case StCollect = 'ST_COLLECT';
    case Std = 'STD';
    case Stddev = 'STDDEV';
    case StddevPop = 'STDDEV_POP';
    case StddevSamp = 'STDDEV_SAMP';
    case Sum = 'SUM';
    case VarPop = 'VAR_POP';
    case VarSamp = 'VAR_SAMP';
    case Variance = 'VARIANCE';

}
