<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * NULL and NOT NULL clauses of a column. The last clause wins, and AUTO_INCREMENT and SERIAL DEFAULT VALUE count as NOT NULL.
 *
 * @api
 */
enum ColumnNullability
{

    /**
     * `NULL`, also after another clause: `NOT NULL NULL`, `AUTO_INCREMENT NULL`
     */
    case Null;

    /**
     * `NOT NULL` without NULL
     */
    case NotNull;

    /**
     * NULL before a clause that makes the column NOT NULL: `NULL NOT NULL`, `NULL AUTO_INCREMENT`.
     * The server does not accept such a column in a primary key.
     */
    case OverriddenNull;

}
