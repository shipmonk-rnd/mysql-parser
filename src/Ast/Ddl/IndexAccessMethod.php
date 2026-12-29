<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Data structure of an index: the word after USING, `index_type` in the MySQL grammar
 *
 * @api
 */
enum IndexAccessMethod: string
{

    case Btree = 'BTREE';
    case Rtree = 'RTREE';
    case Hash = 'HASH';

}
