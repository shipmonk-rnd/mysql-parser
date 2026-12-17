<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * `*`, `table.*` or `schema.table.*` in a select list or in COUNT(*)
 *
 * @api
 */
final class Asterisk extends Expression
{

    /**
     * @param list<string> $qualifier
     */
    public function __construct(
        public readonly array $qualifier,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
