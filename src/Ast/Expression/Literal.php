<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class Literal extends Expression
{

    /**
     * @param string $value decoded text for a string, source text for the other types
     */
    public function __construct(
        public readonly LiteralType $type,
        public readonly string $value,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
