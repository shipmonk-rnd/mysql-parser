<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Alter;

/**
 * Constraints among which the server looks for the name
 *
 * @api
 */
enum ConstraintKeyword: string
{

    /**
     * Only the check constraints
     */
    case Check = 'CHECK';

    /**
     * All constraints: the statement fails when the name is not unique, or is not the name of a check
     */
    case Constraint = 'CONSTRAINT';

}
