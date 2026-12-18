<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\AccountManagement;

/**
 * Resource limit after `WITH` of CREATE USER and ALTER USER
 *
 * @api
 */
enum ResourceLimitType: string
{

    case MaxQueriesPerHour = 'MAX_QUERIES_PER_HOUR';
    case MaxUpdatesPerHour = 'MAX_UPDATES_PER_HOUR';
    case MaxConnectionsPerHour = 'MAX_CONNECTIONS_PER_HOUR';
    case MaxUserConnections = 'MAX_USER_CONNECTIONS';

}
