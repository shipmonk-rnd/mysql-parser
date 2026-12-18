<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * Type of a stored routine
 *
 * @api
 */
enum RoutineType: string
{

    case Function = 'FUNCTION';
    case Procedure = 'PROCEDURE';

}
