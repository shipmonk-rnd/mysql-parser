<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Value of the STORAGE attribute
 *
 * @api
 */
enum ColumnStorage: string
{

    case Default = 'DEFAULT';
    case Disk = 'DISK';
    case Memory = 'MEMORY';

}
