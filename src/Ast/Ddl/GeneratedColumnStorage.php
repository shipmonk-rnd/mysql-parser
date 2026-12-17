<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * How the server stores a generated column
 *
 * @api
 */
enum GeneratedColumnStorage: string
{

    case Virtual = 'VIRTUAL';
    case Stored = 'STORED';

}
