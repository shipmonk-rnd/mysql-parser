<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Value of SQL SECURITY: whose privileges the server checks
 *
 * @api
 */
enum SqlSecurity: string
{

    case Definer = 'DEFINER';
    case Invoker = 'INVOKER';

}
