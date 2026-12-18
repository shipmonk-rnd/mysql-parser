<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * Scope of a system variable
 *
 * @api
 */
enum VariableScope: string
{

    case Global = 'GLOBAL';

    /**
     * `SESSION` or `LOCAL`
     */
    case Session = 'SESSION';

    case Persist = 'PERSIST';

    case PersistOnly = 'PERSIST_ONLY';

}
