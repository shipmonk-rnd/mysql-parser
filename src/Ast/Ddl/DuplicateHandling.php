<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * What CREATE TABLE ... SELECT does with a row that duplicates a unique key
 *
 * @api
 */
enum DuplicateHandling: string
{

    case Ignore = 'IGNORE';
    case Replace = 'REPLACE';

}
