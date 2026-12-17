<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * Item of a CREATE TABLE definition list: column, index, foreign key or check constraint
 *
 * @api
 */
abstract class TableElement extends Node
{

}
