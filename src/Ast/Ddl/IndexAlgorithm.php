<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Index type after USING
 *
 * @api
 */
enum IndexAlgorithm: string
{

    case Btree = 'BTREE';
    case Rtree = 'RTREE';
    case Hash = 'HASH';

}
