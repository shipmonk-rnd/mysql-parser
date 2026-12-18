<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Expression;

use function array_key_last;
use function count;

/**
 * Name of a column (`column`, `table.column` or `schema.table.column`), or another plain name in an expression position:
 * a variable of a stored program, `NEW.column` in a trigger, or a word value like OFF in SET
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
