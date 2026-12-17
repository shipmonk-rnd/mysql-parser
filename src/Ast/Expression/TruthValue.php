<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Right side of `IS [NOT]`
 *
 * @api
 */
enum TruthValue: string
{

    case Null = 'NULL';
    case True = 'TRUE';
    case False = 'FALSE';
    case Unknown = 'UNKNOWN';

}
