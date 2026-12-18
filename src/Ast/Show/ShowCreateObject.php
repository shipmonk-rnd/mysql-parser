<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * Object type of ShowCreateStatement
 *
 * @api
 */
enum ShowCreateObject: string
{

    case Event = 'EVENT';
    case Function = 'FUNCTION';
    case Procedure = 'PROCEDURE';
    case Table = 'TABLE';
    case Trigger = 'TRIGGER';
    case View = 'VIEW';

}
