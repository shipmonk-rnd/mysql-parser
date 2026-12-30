<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser;

use LogicException;
use function explode;
use function preg_match;
use function strtoupper;
use function trim;

/**
 * Server settings that change how MySQL 8.0 reads SQL text.
 *
 * The server version has no default value. The flags are off, as in the default sql_mode of the server.
 * A `SET sql_mode = ...` inside the parsed text does not change the options.
 *
 * @api
 */
final class ParserOptions
{

    /**
     * Values that MySQL 8.0.40 accepts in sql_mode
     */
    private const SQL_MODES = [
        'ALLOW_INVALID_DATES' => true,
        'ANSI' => true,
        'ANSI_QUOTES' => true,
        'ERROR_FOR_DIVISION_BY_ZERO' => true,
        'HIGH_NOT_PRECEDENCE' => true,
        'IGNORE_SPACE' => true,
        'NOT_USED' => true,
        'NO_AUTO_VALUE_ON_ZERO' => true,
        'NO_BACKSLASH_ESCAPES' => true,
        'NO_DIR_IN_CREATE' => true,
        'NO_ENGINE_SUBSTITUTION' => true,
        'NO_UNSIGNED_SUBTRACTION' => true,
        'NO_ZERO_DATE' => true,
        'NO_ZERO_IN_DATE' => true,
        'ONLY_FULL_GROUP_BY' => true,
        'PAD_CHAR_TO_FULL_LENGTH' => true,
        'PIPES_AS_CONCAT' => true,
        'REAL_AS_FLOAT' => true,
        'STRICT_ALL_TABLES' => true,
        'STRICT_TRANS_TABLES' => true,
        'TIME_TRUNCATE_FRACTIONAL' => true,
        'TRADITIONAL' => true,
    ];

    /**
     * The grammar of the parser agrees with the server from this version. Older versions do not have all of its syntax.
     */
    private const OLDEST_SERVER_VERSION_ID = 80_034;

    private readonly int $serverVersionId;

    /**
     * Use named arguments for the flags: `new ParserOptions('8.0.40', ansiQuotes: true)`. The order of the flags is not a part of the API.
     *
     * @param string $serverVersion      8.0.34 or a newer 8.0 version, also with a suffix as in the result of `SELECT VERSION()`, e.g. `8.0.40-log`.
     *                                   For another server, give the nearest supported version: the parser then reads the SQL as that version does.
     *                                   The server reads the content of a version comment `/*!80037 ... *\/` when the comment has the same or an older version.
     * @param bool   $ansiQuotes         ANSI_QUOTES: `"a"` is an identifier, not a string
     * @param bool   $pipesAsConcat      PIPES_AS_CONCAT: `a || b` concatenates strings and binds stronger than `^`. It is not a logical OR.
     * @param bool   $noBackslashEscapes NO_BACKSLASH_ESCAPES: a backslash in a string is a plain character
     * @param bool   $highNotPrecedence  HIGH_NOT_PRECEDENCE: `NOT` binds as strong as `!`, thus `NOT a BETWEEN b AND c` is `(NOT a) BETWEEN b AND c`
     * @param bool   $ignoreSpace        IGNORE_SPACE: whitespace can be between the name of a built-in function and `(`, e.g. `COUNT (*)`.
     *                                   Such a name before `(` is not an identifier, thus `CREATE TABLE count (a INT)` is an error.
     *
     * @throws LogicException when the parser does not support the server version
     */
    public function __construct(
        public readonly string $serverVersion,
        public readonly bool $ansiQuotes = false,
        public readonly bool $pipesAsConcat = false,
        public readonly bool $noBackslashEscapes = false,
        public readonly bool $highNotPrecedence = false,
        public readonly bool $ignoreSpace = false,
    )
    {
        $isVersion80 = preg_match('~^8\.0\.(\d{1,2})(?:-.*)?$~D', $serverVersion, $match) === 1;
        $serverVersionId = 80_000 + (int) ($match[1] ?? 0);
        if (!$isVersion80 || $serverVersionId < self::OLDEST_SERVER_VERSION_ID) {
            throw new LogicException("Server version '{$serverVersion}' is not supported, expected 8.0.34 or a newer 8.0 version. For another server, give the nearest supported version.");
        }

        $this->serverVersionId = $serverVersionId;
    }

    /**
     * Takes the values that the server gives for `SELECT VERSION()` and `SELECT @@sql_mode`.
     *
     * The modes that do not change the parsing have no effect, e.g. STRICT_TRANS_TABLES.
     * ANSI turns on ANSI_QUOTES, PIPES_AS_CONCAT and IGNORE_SPACE.
     *
     * @param string $serverVersion see the constructor
     * @param string $sqlMode       names with commas between them, in any letter case; spaces around a name have no effect
     *
     * @throws LogicException when MySQL 8.0 does not know a mode, or when the parser does not support the server version
     */
    public static function fromSqlMode(
        string $serverVersion,
        string $sqlMode,
    ): self
    {
        $modes = [];
        foreach (explode(',', $sqlMode) as $item) {
            $name = strtoupper(trim($item));
            if ($name === '') {
                continue;
            }
            if (!isset(self::SQL_MODES[$name])) {
                throw new LogicException("MySQL 8.0 does not know the sql_mode '{$name}'.");
            }
            $modes[$name] = true;
        }

        $isAnsi = isset($modes['ANSI']);

        return new self(
            serverVersion: $serverVersion,
            ansiQuotes: $isAnsi || isset($modes['ANSI_QUOTES']),
            pipesAsConcat: $isAnsi || isset($modes['PIPES_AS_CONCAT']),
            noBackslashEscapes: isset($modes['NO_BACKSLASH_ESCAPES']),
            highNotPrecedence: isset($modes['HIGH_NOT_PRECEDENCE']),
            ignoreSpace: $isAnsi || isset($modes['IGNORE_SPACE']),
        );
    }

    /**
     * Version as a number, as the version comments give it, e.g. 80040
     *
     * @internal
     */
    public function getServerVersionId(): int
    {
        return $this->serverVersionId;
    }

    /**
     * Names of the options with another meaning. A suffix of the version has no meaning, thus `8.0.40` and `8.0.40-log` are equal.
     *
     * @return list<string>
     *
     * @internal
     */
    public function getDifferences(self $other): array
    {
        $differences = [];
        if ($this->serverVersionId !== $other->serverVersionId) {
            $differences[] = 'serverVersion';
        }
        if ($this->ansiQuotes !== $other->ansiQuotes) {
            $differences[] = 'ansiQuotes';
        }
        if ($this->pipesAsConcat !== $other->pipesAsConcat) {
            $differences[] = 'pipesAsConcat';
        }
        if ($this->noBackslashEscapes !== $other->noBackslashEscapes) {
            $differences[] = 'noBackslashEscapes';
        }
        if ($this->highNotPrecedence !== $other->highNotPrecedence) {
            $differences[] = 'highNotPrecedence';
        }
        if ($this->ignoreSpace !== $other->ignoreSpace) {
            $differences[] = 'ignoreSpace';
        }

        return $differences;
    }

}
