<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Object type before the privilege level: `ON TABLE t`, `ON FUNCTION f`, `ON PROCEDURE p`
 *
 * @api
 */
enum PrivilegeObjectType: string
{

    case Table = 'TABLE';
    case Function = 'FUNCTION';
    case Procedure = 'PROCEDURE';

}
