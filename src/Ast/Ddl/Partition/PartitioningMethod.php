<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Partition;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * How rows are assigned to partitions or subpartitions: HASH, KEY, RANGE or LIST
 *
 * @api
 */
abstract class PartitioningMethod extends Node
{

}
