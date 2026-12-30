<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Lexer;

use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function ltrim;
use function ord;
use function preg_match;
use function strcmp;
use function strcspn;
use function strlen;
use function strpos;
use function strspn;
use function strtoupper;
use function substr;

/**
 * Splits MySQL 8.0 source text to tokens. It follows the server lexer with the version and the sql_mode of the options:
 * they decide if a version comment is read, if double quotes delimit strings and if backslash is an escape character.
 *
 * Client-side extensions: `?` and `:name` placeholders are accepted everywhere a literal can be.
 *
 * @internal
 */
final class Lexer
{

    private const IDENTIFIER_CHARS = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ_$'
        . "\x80\x81\x82\x83\x84\x85\x86\x87\x88\x89\x8a\x8b\x8c\x8d\x8e\x8f\x90\x91\x92\x93\x94\x95\x96\x97\x98\x99\x9a\x9b\x9c\x9d\x9e\x9f"
        . "\xa0\xa1\xa2\xa3\xa4\xa5\xa6\xa7\xa8\xa9\xaa\xab\xac\xad\xae\xaf\xb0\xb1\xb2\xb3\xb4\xb5\xb6\xb7\xb8\xb9\xba\xbb\xbc\xbd\xbe\xbf"
        . "\xc0\xc1\xc2\xc3\xc4\xc5\xc6\xc7\xc8\xc9\xca\xcb\xcc\xcd\xce\xcf\xd0\xd1\xd2\xd3\xd4\xd5\xd6\xd7\xd8\xd9\xda\xdb\xdc\xdd\xde\xdf"
        . "\xe0\xe1\xe2\xe3\xe4\xe5\xe6\xe7\xe8\xe9\xea\xeb\xec\xed\xee\xef\xf0\xf1\xf2\xf3\xf4\xf5\xf6\xf7\xf8\xf9\xfa\xfb\xfc\xfd\xfe\xff";

    /**
     * Characters of a name directly after `@`: the identifier characters and the dot
     */
    private const NAME_AFTER_AT_CHARS = self::IDENTIFIER_CHARS . '.';

    private const DIGITS = '0123456789';

    private const MAX_INTEGER = '18446744073709551615';

    private const HEX_DIGITS = '0123456789abcdefABCDEF';

    /**
     * Characters that the server lexer joins to one operator, also when no such operator exists
     */
    private const COMPARISON_CHARS = '=<>!';

    private const COMPARISON_OPERATORS = [
        '=' => true,
        '<' => true,
        '>' => true,
        '<=' => true,
        '>=' => true,
        '<>' => true,
        '!=' => true,
        '<<' => true,
        '>>' => true,
        '<=>' => true,
    ];

    private const THREE_CHAR_SYMBOLS = ['->>' => true];

    private const TWO_CHAR_SYMBOLS = [
        ':=' => true,
        '||' => true,
        '&&' => true,
        '->' => true,
    ];

    private const ONE_CHAR_SYMBOLS = '()[],;.+-*/%~^|&{}@:';

    /**
     * Words that the server lexer maps to the token of another word.
     * Token::$upper holds the canonical word, thus the parser checks one spelling only.
     */
    private const SYNONYMS = [
        'SOME' => 'ANY',
        'INT8' => 'BIGINT',
        'CHARACTER' => 'CHAR',
        'FIELDS' => 'COLUMNS',
        'SCHEMA' => 'DATABASE',
        'SCHEMAS' => 'DATABASES',
        'DEC' => 'DECIMAL',
        'DESCRIBE' => 'EXPLAIN',
        'DISTINCTROW' => 'DISTINCT',
        'FLOAT8' => 'DOUBLE',
        'FLOAT4' => 'FLOAT',
        'GEOMCOLLECTION' => 'GEOMETRYCOLLECTION',
        'INT4' => 'INT',
        'INTEGER' => 'INT',
        'INT1' => 'TINYINT',
        'INT2' => 'SMALLINT',
        'INT3' => 'MEDIUMINT',
        'MIDDLEINT' => 'MEDIUMINT',
        'IO_THREAD' => 'RELAY_THREAD',
        'NDB' => 'NDBCLUSTER',
        'RLIKE' => 'REGEXP',
        'LOCALTIME' => 'CURRENT_TIMESTAMP',
        'LOCALTIMESTAMP' => 'CURRENT_TIMESTAMP',
        'VARCHARACTER' => 'VARCHAR',
        'SQL_TSI_DAY' => 'DAY',
        'SQL_TSI_HOUR' => 'HOUR',
        'SQL_TSI_MINUTE' => 'MINUTE',
        'SQL_TSI_MONTH' => 'MONTH',
        'SQL_TSI_QUARTER' => 'QUARTER',
        'SQL_TSI_SECOND' => 'SECOND',
        'SQL_TSI_WEEK' => 'WEEK',
        'SQL_TSI_YEAR' => 'YEAR',
    ];

    /**
     * Keywords after which the server reads a hint comment
     */
    private const HINT_INTRODUCERS = [
        'SELECT' => true,
        'INSERT' => true,
        'REPLACE' => true,
        'UPDATE' => true,
        'DELETE' => true,
    ];

    public function __construct(
        private readonly ParserOptions $options,
    )
    {
    }

    /**
     * @param bool $isFragment the text is a part of a statement, thus a version comment can be open at its end
     * @return list<Token> the last token is always of type End
     *
     * @throws SqlSyntaxException
     */
    public function tokenize(
        string $sql,
        bool $isFragment = false,
    ): array
    {
        $tokens = [];
        $length = strlen($sql);
        $position = 0;
        $inExecutableComment = false;
        $previous = null;
        $serverVersionId = $this->options->getServerVersionId();
        $ansiQuotes = $this->options->ansiQuotes;
        $backslashEscapes = !$this->options->noBackslashEscapes;

        while ($position < $length) {
            $char = $sql[$position];

            if ($char === ' ' || $char === "\n" || $char === "\t" || $char === "\r" || $char === "\f" || $char === "\v") {
                $position++;
                continue;
            }

            if ($char === '#') {
                $position = $this->skipLineComment($sql, $position, $length);
                continue;
            }

            if ($char === '-' && $this->isDoubleDashComment($sql, $position, $length)) {
                $position = $this->skipLineComment($sql, $position, $length);
                continue;
            }

            if ($char === '/' && $position + 1 < $length && $sql[$position + 1] === '*') {
                $next = $position + 2 < $length ? $sql[$position + 2] : '';

                if ($next === '!') {
                    $position += 3;
                    // MySQL 8.0 reads a version of exactly 5 digits; a sixth digit is a part of the SQL text
                    if (strspn($sql, self::DIGITS, $position, 5) === 5) {
                        if ((int) substr($sql, $position, 5) > $serverVersionId) {
                            $position = $this->skipNestedBlockComment($sql, $position, $length);
                            continue;
                        }
                        $position += 5;
                    }
                    $inExecutableComment = true;
                    continue;
                }

                if ($next === '+' && $previous !== null && $previous->type === TokenType::Word && isset(self::HINT_INTRODUCERS[$previous->upper])) {
                    $end = $this->skipBlockComment($sql, $position + 2, $length);
                    $previous = new Token(TokenType::OptimizerHint, substr($sql, $position, $end - $position), '', $position);
                    $tokens[] = $previous;
                    $position = $end;
                    continue;
                }

                $position = $this->skipBlockComment($sql, $position + 2, $length);
                continue;
            }

            if ($inExecutableComment && $char === '*' && $position + 1 < $length && $sql[$position + 1] === '/') {
                $inExecutableComment = false;
                $position += 2;
                continue;
            }

            $start = $position;

            if ($char === "'" || $char === '"' || $char === '`') {
                $isIdentifier = $char === '`' || ($char === '"' && $ansiQuotes);
                $position = $this->skipQuoted($sql, $position, $length, $char, $backslashEscapes && !$isIdentifier, what: $isIdentifier ? 'quoted identifier' : 'string');
                if ($isIdentifier && strcspn($sql, "\0", $start, $position - $start) < $position - $start) {
                    throw SqlSyntaxException::create('NUL byte in a quoted identifier', $sql, $start);
                }
                $previous = new Token($isIdentifier ? TokenType::QuotedIdentifier : TokenType::String, substr($sql, $start, $position - $start), '', $start);
                $tokens[] = $previous;
                continue;
            }

            if ($char === '@') {
                // The server reads `@` alone. After `@@` comes the name of a system variable. After `@` and a quote comes a quoted name.
                // Otherwise the characters directly after `@` are a name, also when they are digits or dots: `@1.5`, `@a.b`.
                $previous = new Token(TokenType::Symbol, '@', '@', $start);
                $tokens[] = $previous;
                $position++;
                $next = $position < $length ? $sql[$position] : '';
                if ($next === '@') {
                    $previous = new Token(TokenType::Symbol, '@', '@', $position);
                    $tokens[] = $previous;
                    $position++;
                } elseif ($next !== "'" && $next !== '"' && $next !== '`') {
                    $nameLength = strspn($sql, self::NAME_AFTER_AT_CHARS, $position);
                    if ($nameLength > 0) {
                        $previous = new Token(TokenType::NameAfterAt, substr($sql, $position, $nameLength), '', $position);
                        $tokens[] = $previous;
                        $position += $nameLength;
                    }
                }
                continue;
            }

            if ($char === '?') {
                // the server rejects a name character directly after a parameter marker, e.g. `?AND`
                if ($position + 1 < $length && strspn($sql, self::IDENTIFIER_CHARS, $position + 1, 1) === 1) {
                    throw SqlSyntaxException::create('unexpected character', $sql, $position + 1);
                }
                $previous = new Token(TokenType::Placeholder, '?', '', $start);
                $tokens[] = $previous;
                $position++;
                continue;
            }

            if ($char === ':' && $position + 1 < $length && preg_match('~\G:[a-zA-Z_][a-zA-Z0-9_]*~', $sql, $match, 0, $position) === 1) {
                // `label:BEGIN` is a label of a stored program and `a::b` is not MySQL
                $before = $position > 0 ? $sql[$position - 1] : '';
                $isAfterName = $before !== ''
                    && ($before === ':' || $before === '`' || ($before === '"' && $ansiQuotes) || strpos(self::IDENTIFIER_CHARS, $before) !== false);
                if (!$isAfterName) {
                    $previous = new Token(TokenType::Placeholder, $match[0], '', $start);
                    $tokens[] = $previous;
                    $position += strlen($match[0]);
                    continue;
                }
            }

            $afterDot = $previous !== null
                && $previous->type === TokenType::Symbol
                && $previous->text === '.'
                && $previous->offset === $position - 1;
            // the name of a system variable directly after `@@` is a word, also when it starts with a digit
            $afterAtAt = $previous !== null
                && $previous->type === TokenType::Symbol
                && $previous->text === '@'
                && $previous->offset === $position - 1
                && $position >= 2
                && $sql[$position - 2] === '@';

            if ($char === '.' && $position + 1 < $length && strspn($sql, self::DIGITS, $position + 1, 1) === 1 && !$this->isWordBefore($previous, $position)) {
                $position = $this->readNumberTail($sql, $position, $position, $length, $type);
                $previous = new Token($type, substr($sql, $start, $position - $start), '', $start);
                $tokens[] = $previous;
                continue;
            }

            $ord = ord($char);
            $isIdentifierChar = ($ord >= 0x30 && $ord <= 0x39) // 0-9
                || ($ord >= 0x41 && $ord <= 0x5A) // A-Z
                || ($ord >= 0x61 && $ord <= 0x7A) // a-z
                || $ord === 0x5F // _
                || $ord === 0x24 // $
                || $ord >= 0x80;

            if ($isIdentifierChar) {
                $wordLength = strspn($sql, self::IDENTIFIER_CHARS, $position);
                $word = substr($sql, $position, $wordLength);
                $next = $position + $wordLength < $length ? $sql[$position + $wordLength] : '';

                if (!$afterDot && !$afterAtAt) {
                    if ($next === "'" && $wordLength === 1) {
                        $prefix = $char;
                        if ($prefix === 'x' || $prefix === 'X' || $prefix === 'b' || $prefix === 'B' || $prefix === 'n' || $prefix === 'N') {
                            // a hexadecimal or bit string ends at the next quote: it has no escapes and no doubled quotes
                            $position = $prefix === 'n' || $prefix === 'N'
                                ? $this->skipQuoted($sql, $position + 1, $length, "'", $backslashEscapes, what: 'string')
                                : $this->skipToQuote($sql, $position + 1);
                            $text = substr($sql, $start, $position - $start);
                            $type = match ($prefix) {
                                'x', 'X' => TokenType::HexLiteral,
                                'b', 'B' => TokenType::BitLiteral,
                                default => TokenType::NationalString,
                            };
                            if ($type === TokenType::HexLiteral && !$this->isValidHexString($text)) {
                                throw SqlSyntaxException::create('invalid hexadecimal literal', $sql, $start);
                            }
                            if ($type === TokenType::BitLiteral && preg_match('~^.\'[01]*\'$~D', $text) !== 1) {
                                throw SqlSyntaxException::create('invalid bit literal', $sql, $start);
                            }
                            $previous = new Token($type, $text, '', $start);
                            $tokens[] = $previous;
                            continue;
                        }
                    }

                    if ($ord >= 0x30 && $ord <= 0x39) {
                        $numberEnd = $this->readNumber($sql, $position, $length, $wordLength, $type);
                        if ($numberEnd !== null) {
                            $position = $numberEnd;
                            $previous = new Token($type, substr($sql, $start, $position - $start), '', $start);
                            $tokens[] = $previous;
                            continue;
                        }
                    }
                }

                $position += $wordLength;
                // the server does no keyword lookup for a word directly after a dot or directly before `.name`
                $isName = $afterDot || ($next === '.' && strspn($sql, self::IDENTIFIER_CHARS, $position + 1, 1) === 1);
                $upper = $isName ? '' : strtoupper($word);
                $previous = new Token(TokenType::Word, $word, self::SYNONYMS[$upper] ?? $upper, $start);
                $tokens[] = $previous;
                continue;
            }

            if ($char === '=' || $char === '<' || $char === '>' || $char === '!') {
                $previous = $this->readComparisonOperator($sql, $position);
                $tokens[] = $previous;
                $position += strlen($previous->text);
                continue;
            }

            $three = substr($sql, $position, 3);
            if (isset(self::THREE_CHAR_SYMBOLS[$three])) {
                $previous = new Token(TokenType::Symbol, $three, $three, $start);
                $tokens[] = $previous;
                $position += 3;
                continue;
            }

            $two = substr($sql, $position, 2);
            if (isset(self::TWO_CHAR_SYMBOLS[$two])) {
                $previous = new Token(TokenType::Symbol, $two, $two, $start);
                $tokens[] = $previous;
                $position += 2;
                continue;
            }

            if (strpos(self::ONE_CHAR_SYMBOLS, $char) !== false) {
                $previous = new Token(TokenType::Symbol, $char, $char, $start);
                $tokens[] = $previous;
                $position++;
                continue;
            }

            // the server accepts a NUL byte outside strings and comments only when no token follows it
            if ($char === "\0" && strspn($sql, " \t\n\r\f\v;", $position + 1) === $length - $position - 1) {
                $position++;
                continue;
            }

            throw SqlSyntaxException::create('unexpected character', $sql, $position);
        }

        if ($inExecutableComment && !$isFragment) {
            throw SqlSyntaxException::create('unterminated comment', $sql, $length);
        }

        $tokens[] = new Token(TokenType::End, '', '', $length);

        return $tokens;
    }

    /**
     * The server joins two characters, and after `<` also a third one that is not `<`.
     * It reads an unknown operator as its first character. No rule of the grammar has the `=`, `<` or `>` that it gets then, but `!` is a negation.
     * Thus `!!a` and `!>a` are one negation, and `a =! b` is an error.
     *
     * @throws SqlSyntaxException
     */
    private function readComparisonOperator(
        string $sql,
        int $position,
    ): Token
    {
        $length = strspn($sql, self::COMPARISON_CHARS, $position, 2);
        if ($length === 2 && $sql[$position] === '<') {
            $length += strspn($sql, '=>!', $position + 2, 1);
        }

        $operator = substr($sql, $position, $length);
        if (isset(self::COMPARISON_OPERATORS[$operator])) {
            return new Token(TokenType::Symbol, $operator, $operator, $position);
        }
        if ($operator[0] === '!') {
            return new Token(TokenType::Symbol, $operator, '!', $position);
        }

        throw SqlSyntaxException::create('unknown operator', $sql, $position);
    }

    private function isDoubleDashComment(
        string $sql,
        int $position,
        int $length,
    ): bool
    {
        if ($position + 1 >= $length || $sql[$position + 1] !== '-') {
            return false;
        }

        if ($position + 2 >= $length) {
            return true;
        }

        // a space or a control character, also DEL
        $third = ord($sql[$position + 2]);

        return $third === 0x20 || $third < 0x20 || $third === 0x7F;
    }

    /**
     * A NUL byte also ends the comment: the server then reads it as the next character.
     */
    private function skipLineComment(
        string $sql,
        int $position,
        int $length,
    ): int
    {
        $end = $position + strcspn($sql, "\n\0", $position);
        if ($end < $length && $sql[$end] === "\n") {
            return $end + 1;
        }

        return $end;
    }

    /**
     * @param int $position offset after the comment opening
     *
     * @throws SqlSyntaxException
     */
    private function skipBlockComment(
        string $sql,
        int $position,
        int $length,
    ): int
    {
        $end = strpos($sql, '*/', $position);
        if ($end === false) {
            throw SqlSyntaxException::create('unterminated comment', $sql, $length);
        }

        return $end + 2;
    }

    /**
     * Skips the rest of a version comment that the server does not run. It can contain plain comments.
     *
     * @throws SqlSyntaxException
     */
    private function skipNestedBlockComment(
        string $sql,
        int $position,
        int $length,
    ): int
    {
        $depth = 1;
        while ($depth > 0) {
            $close = strpos($sql, '*/', $position);
            if ($close === false) {
                throw SqlSyntaxException::create('unterminated comment', $sql, $length);
            }
            $open = strpos($sql, '/*', $position);
            if ($open !== false && $open < $close) {
                $depth++;
                $position = $open + 2;
            } else {
                $depth--;
                $position = $close + 2;
            }
        }

        return $position;
    }

    /**
     * @param int $position offset of the opening quote
     * @return int offset after the closing quote
     *
     * @throws SqlSyntaxException
     */
    private function skipToQuote(
        string $sql,
        int $position,
    ): int
    {
        $end = strpos($sql, "'", $position + 1);
        if ($end === false) {
            throw SqlSyntaxException::create('unterminated string', $sql, $position);
        }

        return $end + 1;
    }

    /**
     * @param int $position offset of the opening quote
     * @return int offset after the closing quote
     *
     * @throws SqlSyntaxException
     */
    private function skipQuoted(
        string $sql,
        int $position,
        int $length,
        string $quote,
        bool $backslashEscapes,
        string $what,
    ): int
    {
        $start = $position;
        $position++;

        while ($position < $length) {
            $char = $sql[$position];

            if ($backslashEscapes && $char === '\\') {
                $position += 2;
                continue;
            }

            if ($char === $quote) {
                if ($position + 1 < $length && $sql[$position + 1] === $quote) {
                    $position += 2;
                    continue;
                }

                return $position + 1;
            }

            $position++;
        }

        throw SqlSyntaxException::create("unterminated {$what}", $sql, $start);
    }

    /**
     * Reads a token that starts with a digit. A run of identifier characters that is not a number is an identifier.
     *
     * @param int $wordLength length of the identifier characters run at $position
     * @return int|null offset after the number, null when the run is an identifier
     *
     * @param-out TokenType $type
     *
     * @throws SqlSyntaxException
     */
    private function readNumber(
        string $sql,
        int $position,
        int $length,
        int $wordLength,
        ?TokenType &$type,
    ): ?int
    {
        $type = TokenType::Integer;
        $digits = strspn($sql, self::DIGITS, $position);

        if ($digits === $wordLength) {
            $end = $position + $digits;
            if ($end < $length && $sql[$end] === '.') {
                return $this->readNumberTail($sql, $position, $end, $length, $type);
            }

            // the server reads a number above the unsigned 64-bit range as a decimal number
            $maxDigits = strlen(self::MAX_INTEGER);
            if ($digits >= $maxDigits) {
                $significant = ltrim(substr($sql, $position, $digits), '0');
                $excess = strlen($significant) - $maxDigits;
                if ($excess > 0 || ($excess === 0 && strcmp($significant, self::MAX_INTEGER) > 0)) {
                    $type = TokenType::Decimal;
                }
            }

            return $end;
        }

        $word = substr($sql, $position, $wordLength);

        if ($digits === 1 && $sql[$position] === '0') {
            $marker = $word[1];
            if ($marker === 'x' && $wordLength > 2 && strspn($word, self::HEX_DIGITS, 2) === $wordLength - 2) {
                $type = TokenType::HexLiteral;

                return $position + $wordLength;
            }
            if ($marker === 'b' && $wordLength > 2 && strspn($word, '01', 2) === $wordLength - 2) {
                $type = TokenType::BitLiteral;

                return $position + $wordLength;
            }
        }

        $afterDigits = $word[$digits];
        if ($afterDigits === 'e' || $afterDigits === 'E') {
            $exponentStart = $position + $digits + 1;
            if ($digits + 1 === $wordLength) {
                // 1e+5, 1e-5
                if (
                    $exponentStart + 1 < $length
                    && ($sql[$exponentStart] === '+' || $sql[$exponentStart] === '-')
                    && strspn($sql, self::DIGITS, $exponentStart + 1, 1) === 1
                ) {
                    $type = TokenType::Float;

                    return $exponentStart + 1 + strspn($sql, self::DIGITS, $exponentStart + 1);
                }

                return null;
            }

            // the server ends a float after its exponent digits, thus `1e1x` is `1e1 x`
            $exponentDigits = strspn($sql, self::DIGITS, $exponentStart, $wordLength - $digits - 1);
            if ($exponentDigits > 0) {
                $type = TokenType::Float;

                return $exponentStart + $exponentDigits;
            }
        }

        return null;
    }

    /**
     * Reads the rest of a number from its decimal point at $position.
     * After a decimal point, the server reads `e` as the start of an exponent, thus digits must follow it.
     *
     * @param-out TokenType $type
     * @throws SqlSyntaxException
     */
    private function readNumberTail(
        string $sql,
        int $start,
        int $position,
        int $length,
        ?TokenType &$type,
    ): int
    {
        $type = TokenType::Decimal;
        $position++;
        $position += strspn($sql, self::DIGITS, $position);

        if ($position < $length && ($sql[$position] === 'e' || $sql[$position] === 'E')) {
            $exponent = $position + 1;
            if ($exponent < $length && ($sql[$exponent] === '+' || $sql[$exponent] === '-')) {
                $exponent++;
            }
            $exponentDigits = strspn($sql, self::DIGITS, $exponent);
            if ($exponentDigits === 0) {
                throw SqlSyntaxException::create('invalid number', $sql, $start);
            }
            $type = TokenType::Float;

            return $exponent + $exponentDigits;
        }

        return $position;
    }

    /**
     * After an unquoted name, the server reads `.5` as a dot and a name. After a quoted name, it reads a number.
     */
    private function isWordBefore(
        ?Token $previous,
        int $position,
    ): bool
    {
        return $previous !== null && $previous->type === TokenType::Word && $previous->offset + strlen($previous->text) === $position;
    }

    private function isValidHexString(string $text): bool
    {
        $digits = substr($text, 2, -1);

        return strspn($digits, self::HEX_DIGITS) === strlen($digits) && strlen($digits) % 2 === 0;
    }

}
