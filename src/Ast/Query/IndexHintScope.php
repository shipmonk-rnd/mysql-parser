<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Part of the query that an index hint is for
 *
 * @api
 */
enum IndexHintScope: string
{

    case Join = 'JOIN';
    case OrderBy = 'ORDER BY';
    case GroupBy = 'GROUP BY';

}
