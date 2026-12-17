<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use function array_key_last;
use function count;

/**
 * Column reference: column, table.column or schema.table.column
 *
 * @api
 */
final class Identifier extends Expression
{

    /**
     * @param non-empty-list<string> $parts
     */
    public function __construct(
        public readonly array $parts,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

    public function getName(): string
    {
        $parts = $this->parts;

        return $parts[array_key_last($parts)];
    }

    public function isQualified(): bool
    {
        return count($this->parts) > 1;
    }

}
