<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Direction of an ORDER BY item or an index part
 *
 * @api
 */
enum SortDirection: string
{

    case Asc = 'ASC';
    case Desc = 'DESC';

}
