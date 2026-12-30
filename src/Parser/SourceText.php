<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use ShipMonk\MySqlParser\ParserOptions;

/**
 * Text that one call of the parser reads. All nodes of that call share it.
 *
 * @internal
 */
final class SourceText
{

    public function __construct(
        public readonly string $text,
        public readonly ParserOptions $options,
    )
    {
    }

}
