<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * First word of an index hint
 *
 * @api
 */
enum IndexHintAction: string
{

    case Use = 'USE';
    case Force = 'FORCE';
    case Ignore = 'IGNORE';

}
