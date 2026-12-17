<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * What a JSON function returns in place of a missing value or an error
 *
 * @api
 */
enum JsonFallbackKind: string
{

    case Error = 'ERROR';
    case Null = 'NULL';
    case Default = 'DEFAULT';

}
