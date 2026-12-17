<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * @api
 */
final class IntoClause extends Node
{

    /**
     * @param string $target `OUTFILE`, `DUMPFILE` or `VARIABLES`
     */
    public function __construct(
        public readonly string $target,
    )
    {
    }

}
