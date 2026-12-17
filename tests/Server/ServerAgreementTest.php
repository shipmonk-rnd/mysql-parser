<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Lexer\Lexer;
use ShipMonk\MySqlParser\Lexer\Token;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_map;
use function array_pop;
use function array_splice;
use function count;
use function file_get_contents;
use function getenv;
use function implode;
use function is_int;
use function mt_rand;
use function mt_srand;
use function preg_split;
use function strlen;
use function substr;
use function trim;

/**
 * Compares the parser with the syntax check of the real MySQL server.
 * The server prepares each statement and does not execute it.
 */
final class ServerAgreementTest extends TestCase
{

    private const ER_PARSE_ERROR = 1_064;

    private const CLIENT_ERROR = -1;

    private const MUTANTS_PER_STATEMENT = 6;

    /**
     * Tokens that no rule of the grammar accepts in this order
     */
    private const UNPARSABLE_TAIL = ' ) ) @@@ (';

    private const REPLACEMENT_TOKENS = [
        '(',
        ')',
        ',',
        '.',
        '*',
        '=',
        'a',
        '1',
        "'x'",
        'NOT',
        'NULL',
        'DEFAULT',
        'KEY',
        'INDEX',
        'TABLE',
        'ON',
        'AND',
        'SET',
        'BY',
        'AS',
        'FROM',
    ];

    #[DataProvider('provideAcceptedStatements')]
    public function testServerAndParserAcceptStatement(string $sql): void
    {
        $serverErrorCode = self::getServerErrorCode(self::createPdo(), $sql);

        self::assertNotSame(self::CLIENT_ERROR, $serverErrorCode);
        self::assertNotSame(self::ER_PARSE_ERROR, $serverErrorCode, 'The server must accept the statement.');
        self::assertNull(self::getParserError($sql));
    }

    #[DataProvider('provideRejectedStatements')]
    public function testServerAndParserRejectStatement(string $sql): void
    {
        self::assertSame(self::ER_PARSE_ERROR, self::getServerErrorCode(self::createPdo(), $sql), 'The server must reject the statement.');
        self::assertNotNull(self::getParserError($sql));
    }

    /**
     * A mutant is a valid statement with one token deleted, duplicated, swapped or replaced.
     * The parser must accept each mutant that the server accepts.
     */
    public function testParserAcceptsEachMutantThatServerAccepts(): void
    {
        $pdo = self::createPdo();
        $lexer = new Lexer();
        mt_srand(1); // the same mutants in each run
        $acceptedByServer = 0;
        $falseRejects = [];

        foreach (self::readStatements('accepted') as $sql) {
            $tokens = self::getTokenTexts($lexer, $sql);

            for ($i = 0; $i < self::MUTANTS_PER_STATEMENT; $i++) {
                $mutant = self::mutate($tokens);
                if ($mutant === '' || !self::isAcceptedByServer($pdo, $mutant)) {
                    continue;
                }

                $acceptedByServer++;
                $parserError = self::getParserError($mutant);
                if ($parserError !== null) {
                    $falseRejects[] = "{$mutant}\n    {$parserError}";
                }
            }
        }

        self::assertGreaterThan(100, $acceptedByServer);
        self::assertSame([], $falseRejects);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideAcceptedStatements(): iterable
    {
        foreach (self::readStatements('accepted') as $sql) {
            yield [$sql];
        }
    }

    /**
     * @return iterable<array{string}>
     */
    public static function provideRejectedStatements(): iterable
    {
        foreach (self::readStatements('rejected') as $sql) {
            yield [$sql];
        }
    }

    /**
     * @return list<string>
     */
    private static function readStatements(string $name): array
    {
        $content = file_get_contents(__DIR__ . "/../Data/{$name}.sql");
        self::assertNotFalse($content);

        $statements = preg_split('~\n;\n~', trim($content));
        self::assertNotFalse($statements);

        return $statements;
    }

    private static function createPdo(): PDO
    {
        return new PDO(
            self::getEnv('MYSQL_DSN', 'mysql:host=127.0.0.1;port=33080;dbname=test;charset=utf8mb4'),
            self::getEnv('MYSQL_USER', 'root'),
            self::getEnv('MYSQL_PASSWORD', 'root'),
            [
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ],
        );
    }

    private static function getEnv(
        string $name,
        string $default,
    ): string
    {
        $value = getenv($name);

        return $value === false ? $default : $value;
    }

    /**
     * @return int|null error code of the server-side prepare, null when the server prepared the statement,
     *                  CLIENT_ERROR when the client library refused the text and the server did not see it
     */
    private static function getServerErrorCode(
        PDO $pdo,
        string $sql,
    ): ?int
    {
        try {
            $pdo->prepare(self::replaceNamedPlaceholders($sql));

            return null;
        } catch (PDOException $e) {
            $errorCode = $e->errorInfo[1] ?? null;

            return is_int($errorCode) ? $errorCode : self::CLIENT_ERROR;
        }
    }

    /**
     * The server stops at the first error. An error other than a syntax error can hide a syntax error after it.
     * The statement is accepted only when the server reads it to its end: then unparsable tokens after it give a syntax error.
     */
    private static function isAcceptedByServer(
        PDO $pdo,
        string $sql,
    ): bool
    {
        $errorCode = self::getServerErrorCode($pdo, $sql);

        if ($errorCode === null) {
            return true;
        }
        if ($errorCode === self::ER_PARSE_ERROR || $errorCode === self::CLIENT_ERROR) {
            return false;
        }

        return self::getServerErrorCode($pdo, $sql . self::UNPARSABLE_TAIL) === self::ER_PARSE_ERROR;
    }

    private static function getParserError(string $sql): ?string
    {
        try {
            (new MySqlParser())->parse($sql);

            return null;
        } catch (SqlSyntaxException $e) {
            return $e->getMessage();
        }
    }

    /**
     * The server knows only the `?` placeholder.
     */
    private static function replaceNamedPlaceholders(string $sql): string
    {
        try {
            $tokens = (new Lexer())->tokenize($sql);
        } catch (SqlSyntaxException $e) {
            return $sql;
        }

        $result = '';
        $position = 0;
        foreach ($tokens as $token) {
            $result .= substr($sql, $position, $token->offset - $position);
            $result .= $token->type === TokenType::Placeholder ? '?' : $token->text;
            $position = $token->offset + strlen($token->text);
        }

        return $result . substr($sql, $position);
    }

    /**
     * @return list<string>
     */
    private static function getTokenTexts(
        Lexer $lexer,
        string $sql,
    ): array
    {
        $tokens = $lexer->tokenize($sql);
        array_pop($tokens);

        return array_map(
            static fn (Token $token): string => $token->type === TokenType::Placeholder ? '?' : $token->text,
            $tokens,
        );
    }

    /**
     * @param list<string> $tokens
     */
    private static function mutate(array $tokens): string
    {
        $index = mt_rand(0, count($tokens) - 1);

        switch (mt_rand(0, 3)) {
            case 0:
                array_splice($tokens, $index, 1);
                break;

            case 1:
                array_splice($tokens, $index, 0, [$tokens[$index]]);
                break;

            case 2:
                if ($index + 1 < count($tokens)) {
                    [$tokens[$index], $tokens[$index + 1]] = [$tokens[$index + 1], $tokens[$index]];
                }
                break;

            default:
                $tokens[$index] = self::REPLACEMENT_TOKENS[mt_rand(0, count(self::REPLACEMENT_TOKENS) - 1)];
                break;
        }

        return implode(' ', $tokens);
    }

}
