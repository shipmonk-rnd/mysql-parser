<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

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
        public readonly QueryExpression $query,
        public readonly ?string $alias,
        public readonly array $columns,
        public readonly bool $lateral,
    )
    {
    }

    /**
     * @return list<QueryExpression>
     */
    public function getChildren(): array
    {
        return [$this->query];
    }

}
