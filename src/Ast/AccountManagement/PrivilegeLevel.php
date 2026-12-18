<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * Objects of a privilege: `*.*`, `schema.*`, `*` or a table or routine name
 *
 * @api
 */
abstract class PrivilegeLevel extends Node
{

}
