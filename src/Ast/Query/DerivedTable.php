<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Subquery;

/**
 * `[LATERAL] (query) [AS] alias [(columns)]`
 *
 * @api
 */
final class DerivedTable extends TableReference
{

    /**
     * @param list<string> $columns
     */
    public function __construct(
        public readonly Subquery $query,
        public readonly ?string $alias,
        public readonly array $columns,
        public readonly bool $lateral,
    )
    {
    }

    /**
     * @return list<Subquery>
     */
    public function getChildren(): array
    {
        return [$this->query];
    }

}
