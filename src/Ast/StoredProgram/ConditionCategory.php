<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\StoredProgram;

/**
 * Group of SQLSTATE values
 *
 * @api
 */
enum ConditionCategory: string
{

    /**
     * SQLSTATE values that start with `01`
     */
    case SqlWarning = 'SQLWARNING';

    /**
     * SQLSTATE values that start with `02`, e.g. when a cursor has no more rows
     */
    case NotFound = 'NOT FOUND';

    /**
     * SQLSTATE values that do not start with `00`, `01` or `02`
     */
    case SqlException = 'SQLEXCEPTION';

}
