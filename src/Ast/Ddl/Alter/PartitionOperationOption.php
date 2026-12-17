<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * Option after the partition names. CHECK and REPAIR accept only some of them.
 *
 * @api
 */
enum PartitionOperationOption: string
{

    case Quick = 'QUICK';
    case Fast = 'FAST';
    case Medium = 'MEDIUM';
    case Extended = 'EXTENDED';
    case Changed = 'CHANGED';
    case UseFrm = 'USE_FRM';
    case ForUpgrade = 'FOR UPGRADE';

}
