<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Lexer;

/**
 * @internal
 */
final class Token
{

    /**
     * @param string $text   exact source text of the token
     * @param string $upper  upper-case text for symbols and words (the canonical one for a synonym, e.g. INT for INTEGER, or `!` for `!!`), empty for other types.
     *                       Also empty for a word that is only a name: a word directly after a dot or directly before `.name`.
     * @param int    $offset byte offset in the source
     */
    public function __construct(
        public readonly TokenType $type,
        public readonly string $text,
        public readonly string $upper,
        public readonly int $offset,
    )
    {
    }

}
