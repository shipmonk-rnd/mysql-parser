<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * End of the text that TRIM changes
 *
 * @api
 */
enum TrimDirection: string
{

    case Leading = 'LEADING';
    case Trailing = 'TRAILING';
    case Both = 'BOTH';

}
