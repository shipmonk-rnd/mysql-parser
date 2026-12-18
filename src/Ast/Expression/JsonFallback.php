<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `{ERROR | NULL | DEFAULT value} ON {EMPTY | ERROR}` of JSON_VALUE and of a JSON_TABLE column
 *
 * @api
 */
final class JsonFallback extends Node
{

    /**
     * @param Expression|null $default value of the DEFAULT kind
     */
    public function __construct(
        public readonly JsonFallbackKind $kind,
        public readonly ?Expression $default,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return self::collect($this->default);
    }

}
