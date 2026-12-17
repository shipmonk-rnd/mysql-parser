<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * What a window function does with NULL values
 *
 * @api
 */
enum NullTreatment: string
{

    case Respect = 'RESPECT';
    case Ignore = 'IGNORE';

}
