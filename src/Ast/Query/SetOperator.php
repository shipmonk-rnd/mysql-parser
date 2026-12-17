<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Operator of a SetOperation
 *
 * @api
 */
enum SetOperator: string
{

    case Union = 'UNION';
    case Except = 'EXCEPT';
    case Intersect = 'INTERSECT';

}
