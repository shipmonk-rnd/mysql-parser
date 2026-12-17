<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Value of the COLUMN_FORMAT attribute
 *
 * @api
 */
enum ColumnFormat: string
{

    case Default = 'DEFAULT';
    case Fixed = 'FIXED';
    case Dynamic = 'DYNAMIC';

}
