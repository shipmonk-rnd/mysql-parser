<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Quantifier of a SetOperation
 *
 * @api
 */
enum SetQuantifier: string
{

    case All = 'ALL';
    case Distinct = 'DISTINCT';

}
