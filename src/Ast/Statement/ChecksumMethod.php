<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * Option of CHECKSUM TABLE
 *
 * @api
 */
enum ChecksumMethod: string
{

    case Quick = 'QUICK';
    case Extended = 'EXTENDED';

}
