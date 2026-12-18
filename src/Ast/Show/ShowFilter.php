<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `LIKE 'pattern'` or `WHERE condition` at the end of a SHOW statement
 *
 * @api
 */
abstract class ShowFilter extends Node
{

}
