<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * Objects of one database that ShowDatabaseObjectsStatement lists
 *
 * @api
 */
enum ShowDatabaseObjects: string
{

    case Events = 'EVENTS';
    case OpenTables = 'OPEN TABLES';
    case TableStatus = 'TABLE STATUS';
    /**
     * `TRIGGERS` or `FULL TRIGGERS`, which give the same result
     */
    case Triggers = 'TRIGGERS';

}
