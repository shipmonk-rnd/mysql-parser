<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Attribute after a data type
 *
 * @api
 */
enum DataTypeAttribute: string
{

    case Signed = 'SIGNED';
    case Unsigned = 'UNSIGNED';
    case Zerofill = 'ZEROFILL';
    case Ascii = 'ASCII';
    case Unicode = 'UNICODE';
    case Byte = 'BYTE';
    case Binary = 'BINARY';

}
