<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

/**
 * @api
 */
final class SystemVariable extends Expression
{

    /**
     * @param string $name name with the scope prefix when given, e.g. `global.sort_buffer_size`
     */
    public function __construct(
        public readonly string $name,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
