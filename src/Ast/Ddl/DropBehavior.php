<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Last word of DROP TABLE
 *
 * @api
 */
enum DropBehavior: string
{

    case Restrict = 'RESTRICT';
    case Cascade = 'CASCADE';

}
