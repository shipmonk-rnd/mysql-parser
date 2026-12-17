<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Type of the value that GET_FORMAT describes
 *
 * @api
 */
enum GetFormatType: string
{

    case Date = 'DATE';
    case Time = 'TIME';
    /**
     * `DATETIME` or `TIMESTAMP`
     */
    case Datetime = 'DATETIME';

}
