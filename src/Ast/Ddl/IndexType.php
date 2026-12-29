<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Data structure of an index: the word after USING.
 * IndexKind tells what the index is for: PRIMARY KEY, UNIQUE, FULLTEXT, SPATIAL or a plain index.
 *
 * @api
 */
enum IndexType: string
{

    case Btree = 'BTREE';
    case Rtree = 'RTREE';
    case Hash = 'HASH';

}
