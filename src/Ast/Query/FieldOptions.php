<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `{FIELDS | COLUMNS} [TERMINATED BY 'text'] [[OPTIONALLY] ENCLOSED BY 'text'] [ESCAPED BY 'text']`
 * The server uses the last of repeated options.
 *
 * @api
 */
final class FieldOptions extends Node
{

    /**
     * @param Literal|null $terminatedBy       string, hexadecimal or bit literal
     * @param Literal|null $enclosedBy         string, hexadecimal or bit literal
     * @param bool         $optionallyEnclosed true when an ENCLOSED option has the OPTIONALLY keyword
     * @param Literal|null $escapedBy          string, hexadecimal or bit literal
     */
    public function __construct(
        public readonly ?Literal $terminatedBy,
        public readonly ?Literal $enclosedBy,
        public readonly bool $optionallyEnclosed,
        public readonly ?Literal $escapedBy,
    )
    {
    }

    /**
     * @return list<Literal>
     */
    public function getChildren(): array
    {
        return self::collectInSourceOrder($this->terminatedBy, $this->enclosedBy, $this->escapedBy);
    }

}
