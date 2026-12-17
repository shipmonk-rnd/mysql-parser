<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `SELECT ... [FROM ...] [WHERE ...] [GROUP BY ...] [HAVING ...] [WINDOW ...]`
 *
 * @api
 */
final class SelectSpecification extends QueryBody
{

    /**
     * @param list<string>               $options upper-case options, e.g. `DISTINCT` or `SQL_CALC_FOUND_ROWS`
     * @param non-empty-list<SelectItem> $items
     * @param list<TableReference>       $from
     * @param list<Expression>           $groupBy
     * @param list<WindowSpecification>  $windows
     */
    public function __construct(
        public readonly array $options,
        public readonly array $items,
        public readonly ?IntoClause $into,
        public readonly array $from,
        public readonly ?Expression $where,
        public readonly array $groupBy,
        public readonly bool $withRollup,
        public readonly ?Expression $having,
        public readonly array $windows,
    )
    {
    }

}
