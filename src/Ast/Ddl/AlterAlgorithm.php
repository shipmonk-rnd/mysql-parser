<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Value of the ALGORITHM clause
 *
 * @api
 */
enum AlterAlgorithm: string
{

    case Default = 'DEFAULT';
    case Instant = 'INSTANT';
    case Inplace = 'INPLACE';
    case Copy = 'COPY';

}
