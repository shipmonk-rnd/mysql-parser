<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Value of the LOCK clause
 *
 * @api
 */
enum AlterLock: string
{

    case Default = 'DEFAULT';
    case None = 'NONE';
    case Shared = 'SHARED';
    case Exclusive = 'EXCLUSIVE';

}
