<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * Keywords of a KeywordAction
 *
 * @api
 */
enum KeywordActionKind: string
{

    case Force = 'FORCE';
    case EnableKeys = 'ENABLE KEYS';
    case DisableKeys = 'DISABLE KEYS';
    case DiscardTablespace = 'DISCARD TABLESPACE';
    case ImportTablespace = 'IMPORT TABLESPACE';
    case SecondaryLoad = 'SECONDARY_LOAD';
    case SecondaryUnload = 'SECONDARY_UNLOAD';

}
