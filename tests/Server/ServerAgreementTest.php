<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Statement\GenericStatement;
use ShipMonk\MySqlParser\Lexer\Lexer;
use ShipMonk\MySqlParser\Lexer\Token;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\Ast\SqlModeTest;
use ShipMonk\MySqlParserTests\ParserOptionsTest;
use ShipMonk\MySqlParserTests\StatementFile;
use ShipMonk\MySqlParserTests\VersionRuleTest;
use function array_map;
use function array_pop;
use function array_splice;
use function chr;
use function count;
use function getenv;
use function implode;
use function is_int;
use function mt_rand;
use function mt_srand;
use function strlen;
use function substr;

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

    private static ?string $serverVersion = null;

    #[DataProviderExternal(StatementFile::class, 'provideAccepted')]
    public function testServerAndParserAcceptStatement(
        string $sql,
        string $sqlMode,
    ): void
    {
        $options = self::createOptions($sqlMode);
        $serverErrorCode = self::getServerErrorCode(self::createPdo($sqlMode), $options, $sql);

        self::assertNotSame(self::CLIENT_ERROR, $serverErrorCode);
        self::assertNotSame(self::ER_PARSE_ERROR, $serverErrorCode, 'The server must accept the statement.');
        self::assertNull(self::getParserError($options, $sql));
    }

    #[DataProviderExternal(StatementFile::class, 'provideRejected')]
    public function testServerAndParserRejectStatement(
        string $sql,
        string $sqlMode,
    ): void
    {
        $options = self::createOptions($sqlMode);

        self::assertSame(self::ER_PARSE_ERROR, self::getServerErrorCode(self::createPdo($sqlMode), $options, $sql), 'The server must reject the statement.');
        self::assertNotNull(self::getParserError($options, $sql));
    }

    /**
     * The value of an expression is the value of its grouping in the tree. The grouping with the default sql_mode gives another value.
     */
    #[DataProviderExternal(SqlModeTest::class, 'provideGroupings')]
    public function testServerGroupsExpressionAsParser(
        string $sqlMode,
        string $expression,
        string $grouping,
        string $defaultGrouping,
    ): void
    {
        $value = self::evaluate($sqlMode, $expression);

        self::assertSame($value, self::evaluate($sqlMode, $grouping));
        self::assertSame(self::evaluate('', $expression), self::evaluate('', $defaultGrouping));
        self::assertNotSame($value, self::evaluate('', $expression));
    }

    #[DataProviderExternal(SqlModeTest::class, 'provideStrings')]
    public function testServerReadsStringAsParser(
        string $sqlMode,
        string $literal,
        string $value,
    ): void
    {
        self::assertSame($value, self::evaluate($sqlMode, $literal));
    }

    public function testIgnoreSpaceSkipsSameBytesAsParser(): void
    {
        $pdo = self::createPdo('IGNORE_SPACE');
        $options = self::createOptions('IGNORE_SPACE');

        for ($byte = 0; $byte < 0x80; $byte++) {
            // `#` starts a comment, and the text after `(` is not the same call
            if ($byte === 0x23 || $byte === 0x28) {
                continue;
            }

            $sql = 'SELECT COUNT' . chr($byte) . '(*)';
            $isServerError = self::getServerErrorCode($pdo, $options, $sql) === self::ER_PARSE_ERROR;

            self::assertSame($isServerError, self::getParserError($options, $sql) !== null, "Byte {$byte}");
        }
    }

    #[DataProviderExternal(VersionRuleTest::class, 'provideSubqueriesInPartitioning')]
    public function testServerVersionDecidesAboutSubqueryInPartitioning(string $sql): void
    {
        $options = self::createOptions('');
        $isServerError = self::getServerErrorCode(self::createPdo(''), $options, $sql) === self::ER_PARSE_ERROR;

        self::assertSame($options->getServerVersionId() >= 80_037, $isServerError);
        self::assertSame($isServerError, self::getParserError($options, $sql) !== null);
    }

    public function testServerVersionDecidesAboutVersionComment(): void
    {
        $pdo = self::createPdo('');
        $options = self::createOptions('');
        $read = 'SELECT 1 /*!' . $options->getServerVersionId() . ' + */';
        $skipped = 'SELECT 1 /*!' . ($options->getServerVersionId() + 1) . ' + */';

        self::assertSame(self::ER_PARSE_ERROR, self::getServerErrorCode($pdo, $options, $read));
        self::assertNotNull(self::getParserError($options, $read));
        self::assertNull(self::getServerErrorCode($pdo, $options, $skipped));
        self::assertNull(self::getParserError($options, $skipped));
    }

    /**
     * The parser knows INSTALL COMPONENT by its leading keywords only, thus it accepts this statement for each version.
     */
    public function testServerVersionDecidesAboutSubqueryInInstallComponent(): void
    {
        $sql = "INSTALL COMPONENT 'file://component_a' SET b = (SELECT 1)";
        $options = self::createOptions('');
        $isServerError = self::getServerErrorCode(self::createPdo(''), $options, $sql) === self::ER_PARSE_ERROR;

        self::assertSame($options->getServerVersionId() >= 80_044, $isServerError);

        $statement = (new MySqlParser($options))->parseSingleStatement($sql);
        self::assertInstanceOf(GenericStatement::class, $statement);
        self::assertFalse($statement->isChecked);
    }

    #[DataProviderExternal(ParserOptionsTest::class, 'provideSqlModes')]
    public function testServerKnowsSqlMode(string $sqlMode): void
    {
        $pdo = self::createPdo($sqlMode);
        $statement = $pdo->query('SELECT @@sql_mode');
        self::assertInstanceOf(PDOStatement::class, $statement);
        $normalized = $statement->fetchColumn();

        self::assertIsString($normalized);
        self::assertEquals(self::createOptions($normalized), self::createOptions($sqlMode));
    }

    #[DataProviderExternal(ParserOptionsTest::class, 'provideUnknownSqlModes')]
    public function testServerDoesNotKnowSqlMode(string $sqlMode): void
    {
        $this->expectException(PDOException::class);

        self::createPdo($sqlMode);
    }

    /**
     * A mutant is a valid statement with one token deleted, duplicated, swapped or replaced.
     * The parser must accept each mutant that the server accepts.
     */
    public function testParserAcceptsEachMutantThatServerAccepts(): void
    {
        mt_srand(1); // the same mutants in each run
        $acceptedByServer = 0;
        $falseRejects = [];

        $connections = [];

        foreach (StatementFile::provideAccepted() as [$sql, $sqlMode]) {
            $pdo = $connections[$sqlMode] ??= self::createPdo($sqlMode);
            $options = self::createOptions($sqlMode);
            $tokens = self::getTokenTexts($options, $sql);

            for ($i = 0; $i < self::MUTANTS_PER_STATEMENT; $i++) {
                $mutant = self::mutate($tokens);
                if ($mutant === '' || !self::isAcceptedByServer($pdo, $options, $mutant)) {
                    continue;
                }

                $acceptedByServer++;
                $parserError = self::getParserError($options, $mutant);
                if ($parserError !== null) {
                    $falseRejects[] = "{$sqlMode} {$mutant}\n    {$parserError}";
                }
            }
        }

        self::assertGreaterThan(100, $acceptedByServer);
        self::assertSame([], $falseRejects);
    }

    /**
     * Options with the version of the server that the test uses
     */
    private static function createOptions(string $sqlMode): ParserOptions
    {
        if (self::$serverVersion === null) {
            $statement = self::createPdo('')->query('SELECT VERSION()');
            self::assertInstanceOf(PDOStatement::class, $statement);
            $serverVersion = $statement->fetchColumn();
            self::assertIsString($serverVersion);
            self::$serverVersion = $serverVersion;
        }

        return ParserOptions::fromSqlMode(self::$serverVersion, $sqlMode);
    }

    private static function createPdo(string $sqlMode): PDO
    {
        $pdo = new PDO(
            self::getEnv('MYSQL_DSN', 'mysql:host=127.0.0.1;port=33080;dbname=test;charset=utf8mb4'),
            self::getEnv('MYSQL_USER', 'root'),
            self::getEnv('MYSQL_PASSWORD', 'root'),
            [
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ],
        );
        $pdo->exec("SET SESSION sql_mode = '{$sqlMode}'");

        return $pdo;
    }

    private static function evaluate(
        string $sqlMode,
        string $expression,
    ): mixed
    {
        $statement = self::createPdo($sqlMode)->query("SELECT {$expression}");
        self::assertInstanceOf(PDOStatement::class, $statement);

        return $statement->fetchColumn();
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
        ParserOptions $options,
        string $sql,
    ): ?int
    {
        try {
            $pdo->prepare(self::replaceNamedPlaceholders($options, $sql));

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
        ParserOptions $options,
        string $sql,
    ): bool
    {
        $errorCode = self::getServerErrorCode($pdo, $options, $sql);

        if ($errorCode === null) {
            return true;
        }
        if ($errorCode === self::ER_PARSE_ERROR || $errorCode === self::CLIENT_ERROR) {
            return false;
        }

        return self::getServerErrorCode($pdo, $options, $sql . self::UNPARSABLE_TAIL) === self::ER_PARSE_ERROR;
    }

    private static function getParserError(
        ParserOptions $options,
        string $sql,
    ): ?string
    {
        try {
            (new MySqlParser($options))->parse($sql);

            return null;
        } catch (SqlSyntaxException $e) {
            return $e->getMessage();
        }
    }

    /**
     * The server knows only the `?` placeholder.
     */
    private static function replaceNamedPlaceholders(
        ParserOptions $options,
        string $sql,
    ): string
    {
        try {
            $tokens = (new Lexer($options))->tokenize($sql);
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
        ParserOptions $options,
        string $sql,
    ): array
    {
        $tokens = (new Lexer($options))->tokenize($sql);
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
