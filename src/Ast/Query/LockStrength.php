<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * Lock that a query takes on the rows that it reads
 *
 * @api
 */
enum LockStrength: string
{

    case Update = 'UPDATE';
    /**
     * `FOR SHARE` or `LOCK IN SHARE MODE`
     */
    case Share = 'SHARE';

}
