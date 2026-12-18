<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * Option of CHECK and REPAIR, for a table and for a partition. CHECK accepts QUICK, FAST, MEDIUM, EXTENDED, CHANGED and FOR UPGRADE.
 * REPAIR accepts QUICK, EXTENDED and USE_FRM.
 *
 * @api
 */
enum TableMaintenanceOption: string
{

    case Quick = 'QUICK';
    case Fast = 'FAST';
    case Medium = 'MEDIUM';
    case Extended = 'EXTENDED';
    case Changed = 'CHANGED';
    case UseFrm = 'USE_FRM';
    case ForUpgrade = 'FOR UPGRADE';

}
