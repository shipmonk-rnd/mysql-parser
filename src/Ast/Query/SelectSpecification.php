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
     * @param list<SelectOption>         $options
     * @param non-empty-list<SelectItem> $items
     * @param list<TableReference>       $from
     * @param list<Expression>           $groupBy
     * @param list<WindowSpecification>  $windows
     * @param string|null                $optimizerHints text in the `/*+` comment, e.g. `NO_MERGE(t)`; the parser does not check it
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
        public readonly ?string $optimizerHints = null,
    )
    {
    }

    public function getChildren(): array
    {
        return self::collect($this->items, $this->into, $this->from, $this->where, $this->groupBy, $this->having, $this->windows);
    }

}
