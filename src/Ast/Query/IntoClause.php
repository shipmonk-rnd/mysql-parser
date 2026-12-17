<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * INTO clause of a query: IntoVariables, IntoOutfile or IntoDumpfile
 *
 * @api
 */
abstract class IntoClause extends Node
{

}
