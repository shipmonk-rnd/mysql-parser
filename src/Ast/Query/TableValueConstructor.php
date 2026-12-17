<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `VALUES ROW(...), ROW(...)`
 *
 * @api
 */
final class TableValueConstructor extends QueryBody
{

    /**
     * @param non-empty-list<list<Expression>> $rows
     */
    public function __construct(
        public readonly array $rows,
    )
    {
    }

}
