<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Row from which NTH_VALUE counts
 *
 * @api
 */
enum NthValueOrigin: string
{

    case First = 'FIRST';
    case Last = 'LAST';

}
