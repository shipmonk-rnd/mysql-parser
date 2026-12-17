<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

/**
 * `left UNION|EXCEPT|INTERSECT [ALL|DISTINCT] right`
 *
 * @api
 */
final class SetOperation extends QueryBody
{

    /**
     * @param string      $operator   `UNION`, `EXCEPT` or `INTERSECT`
     * @param string|null $quantifier `ALL` or `DISTINCT`
     */
    public function __construct(
        public readonly QueryBody $left,
        public readonly string $operator,
        public readonly ?string $quantifier,
        public readonly QueryBody $right,
    )
    {
    }

}
