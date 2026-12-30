<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * Diagnostics area that GET DIAGNOSTICS reads
 *
 * @api
 */
enum DiagnosticsArea: string
{

    /**
     * Also when the statement does not name the area
     */
    case Current = 'CURRENT';

    /**
     * Area of the condition that started the handler
     */
    case Stacked = 'STACKED';

}
