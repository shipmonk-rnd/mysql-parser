<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Action of ON DELETE and ON UPDATE
 *
 * @api
 */
enum ReferenceAction: string
{

    case Restrict = 'RESTRICT';
    case Cascade = 'CASCADE';
    case SetNull = 'SET NULL';
    case NoAction = 'NO ACTION';
    case SetDefault = 'SET DEFAULT';

}
