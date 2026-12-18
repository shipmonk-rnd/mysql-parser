<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * What a PartitionOperation does
 *
 * @api
 */
enum PartitionOperationKind: string
{

    case Truncate = 'TRUNCATE';
    case Rebuild = 'REBUILD';
    case Optimize = 'OPTIMIZE';
    case Analyze = 'ANALYZE';
    case Check = 'CHECK';
    case Repair = 'REPAIR';
    case DiscardTablespace = 'DISCARD TABLESPACE';
    case ImportTablespace = 'IMPORT TABLESPACE';

}
