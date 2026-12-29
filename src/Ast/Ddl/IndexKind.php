<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * What an index is for: PRIMARY KEY, UNIQUE, FULLTEXT, SPATIAL or a plain index.
 * IndexType is the data structure of the index: the word after USING.
 *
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
