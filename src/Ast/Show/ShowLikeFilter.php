<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Show;

use ShipMonk\MySqlParser\Ast\Expression\Literal;

/**
 * `LIKE 'pattern'`. The pattern is one string, without a character set introducer.
 *
 * @api
 */
final class ShowLikeFilter extends ShowFilter
{

    public function __construct(
        public readonly Literal $pattern,
    )
    {
    }

    /**
     * @return list<Literal>
     */
    public function getChildren(): array
    {
        return [$this->pattern];
    }

}
