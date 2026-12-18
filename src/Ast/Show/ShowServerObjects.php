<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * Objects of the server that ShowServerObjectsStatement lists
 *
 * @api
 */
enum ShowServerObjects: string
{

    /**
     * `CHARACTER SET`, `CHAR SET` or `CHARSET`
     */
    case CharacterSets = 'CHARACTER SET';

    case Collations = 'COLLATION';
    /**
     * `DATABASES` or `SCHEMAS`
     */
    case Databases = 'DATABASES';

    case FunctionStatus = 'FUNCTION STATUS';
    case ProcedureStatus = 'PROCEDURE STATUS';

}
