<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Value of ALGORITHM in CREATE VIEW and ALTER VIEW
 *
 * @api
 */
enum ViewAlgorithm: string
{

    case Undefined = 'UNDEFINED';
    case Merge = 'MERGE';
    case Temptable = 'TEMPTABLE';

}
