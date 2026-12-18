<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Change of an authentication factor in ALTER USER
 *
 * @api
 */
enum FactorAction: string
{

    case Add = 'ADD';
    case Modify = 'MODIFY';
    case Drop = 'DROP';

}
