<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * @api
 */
enum IndexKind: string
{

    case Index = 'INDEX';
    case Unique = 'UNIQUE';
    case PrimaryKey = 'PRIMARY KEY';
    case Fulltext = 'FULLTEXT';
    case Spatial = 'SPATIAL';

}
