<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Quantifier of a subquery in a comparison
 *
 * @api
 */
enum SubqueryQuantifier: string
{

    case All = 'ALL';
    /**
     * `ANY` or `SOME`
     */
    case Any = 'ANY';

}
