<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class Literal extends Expression
{

    /**
     * @param string      $value   decoded text for a string, date, time and timestamp, source text for the other types
     * @param string|null $charset character set of the introducer, lower-case and without the underscore, e.g. `latin1` for `_latin1'a'`.
     *                             It is `utf8mb3` for the national string `N'a'`. Only a string, hexadecimal and bit literal can have it.
     */
    public function __construct(
        public readonly LiteralType $type,
        public readonly string $value,
        public readonly ?string $charset = null,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
