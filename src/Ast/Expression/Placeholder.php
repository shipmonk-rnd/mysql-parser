<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class Placeholder extends Expression
{

    /**
     * @param string|null $name null for the positional placeholder
     */
    public function __construct(
        public readonly ?string $name,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
