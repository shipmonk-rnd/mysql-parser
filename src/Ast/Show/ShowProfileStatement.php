<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Query\LimitClause;

/**
 * `SHOW PROFILE [type, ...] [FOR QUERY number] [LIMIT ...]`
 *
 * @api
 */
final class ShowProfileStatement extends ShowStatement
{

    /**
     * @param list<ProfileType>   $types types in the source order
     * @param numeric-string|null $query number of the query after FOR QUERY
     */
    public function __construct(
        public readonly array $types,
        public readonly ?string $query,
        public readonly ?LimitClause $limit,
    )
    {
        parent::__construct();
    }

    /**
     * @return list<LimitClause>
     */
    public function getChildren(): array
    {
        return self::collect($this->limit);
    }

}
