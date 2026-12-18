<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl;

/**
 * Scope of WITH CHECK OPTION. The option without a scope is CASCADED.
 *
 * @api
 */
enum ViewCheckOption: string
{

    case Cascaded = 'CASCADED';
    case Local = 'LOCAL';

}
