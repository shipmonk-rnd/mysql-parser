<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser;

use RuntimeException;
use function preg_match;
use function strlen;
use function strrpos;
use function substr;
use function substr_count;

/**
 * @api
 */
final class SqlSyntaxException extends RuntimeException
{

    private function __construct(
        string $message,
        public readonly int $offset,
        public readonly int $sqlLine,
        public readonly int $sqlColumn,
    )
    {
        parent::__construct($message);
    }

    /**
     * @param string $problem what is wrong, e.g. "expected ')'" or "unterminated string"
     * @param int    $offset  byte offset of the problem in $sql
     *
     * @internal
     */
    public static function create(
        string $problem,
        string $sql,
        int $offset,
    ): self
    {
        $before = substr($sql, 0, $offset);
        $line = substr_count($before, "\n") + 1;
        $lastNewline = strrpos($before, "\n");
        $column = $lastNewline === false ? $offset + 1 : $offset - $lastNewline;

        $near = $offset >= strlen($sql)
            ? 'end of input'
            : "near '" . self::shorten(substr($sql, $offset)) . "'";

        return new self("Syntax error {$near} at line {$line}, column {$column}: {$problem}.", $offset, $line, $column);
    }

    /**
     * Keeps at most 40 characters. The text can be invalid UTF-8; then a character is a byte.
     */
    private static function shorten(string $text): string
    {
        $flags = preg_match('~~u', $text) === 1 ? 'su' : 's';

        return preg_match("~^(.{39}).{2}~{$flags}", $text, $matches) === 1
            ? $matches[1] . '…'
            : $text;
    }

}
