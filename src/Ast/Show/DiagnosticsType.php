<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

/**
 * Messages of the diagnostics area
 *
 * @api
 */
enum DiagnosticsType: string
{

    case Errors = 'ERRORS';
    case Warnings = 'WARNINGS';

}
