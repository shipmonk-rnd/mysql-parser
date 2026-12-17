<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Value of the MATCH clause of a reference
 *
 * @api
 */
enum ReferenceMatch: string
{

    case Full = 'FULL';
    case Partial = 'PARTIAL';
    case Simple = 'SIMPLE';

}
