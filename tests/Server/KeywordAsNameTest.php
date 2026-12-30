<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Server;

use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\SqlSyntaxException;
use function array_filter;
use function array_slice;
use function array_values;
use function count;
use function explode;
use function getenv;
use function implode;
use function is_string;
use function strtolower;

/**
 * Most keywords are not reserved, thus they are also names. A rule that starts with such a word must look at the token after it.
 * This test puts each keyword of the server into each place `§` of the statements, one place at a time.
 * The other places get a plain name, thus an error in one place does not hide another one. The parser and the server must agree.
 */
final class KeywordAsNameTest extends TestCase
{

    /**
     * Names of functions with a rule of their own that the server does not list as keywords
     */
    private const FUNCTION_NAMES = ['adddate', 'cast', 'count', 'curdate', 'date_add', 'extract', 'group_concat', 'max', 'now', 'position', 'session_user', 'st_collect', 'substring', 'trim'];

    private const STATEMENTS = [
        'SELECT § FROM t',
        'SELECT 1 = § FROM t §',
        'SELECT a > § + 1, § . a = §',
        'SELECT a §, 1 + 1 § FROM t',
        'SELECT a LIKE b §',
        'SELECT §(1)',
        'SELECT § (1)',
        'SELECT §(a b)',
        'SELECT s.§(1)',
        "SELECT § 'a'",
        'SELECT trim(§), trim(§ FROM §)',
        'SELECT count(§), group_concat(§ ORDER BY § SEPARATOR \'a\')',
        'SELECT INTERVAL(§, 1) §',
        'SELECT a + INTERVAL § DAY, INTERVAL 1 DAY + §',
        'SELECT CASE § WHEN § THEN § ELSE § END §',
        'SELECT CAST(§ AS CHAR), CONVERT(a USING §)',
        'SELECT MATCH(§) AGAINST (§)',
        'SELECT {§ 1}',
        'SELECT SUM(a) OVER (§)',
        'SELECT SUM(a) OVER (§ ORDER BY § ROWS CURRENT ROW)',
        'SELECT RANK() OVER § FROM t WINDOW § AS ()',
        'SELECT 1 INTO §',
        'SELECT * FROM §',
        'SELECT * FROM t §',
        'SELECT * FROM t § JOIN u § ON 1',
        'SELECT * FROM §(a)',
        'SELECT * FROM (SELECT 1) AS §(§)',
        'SELECT * FROM t USE INDEX (§)',
        "SELECT * FROM JSON_TABLE(§, '$' COLUMNS (§ INT PATH '$')) AS §",
        "SELECT * FROM JSON_TABLE(a, '$' COLUMNS (§ FOR ORDINALITY)) a",
        'SELECT * FROM t WHERE § GROUP BY § HAVING § ORDER BY § LIMIT §',
        'SELECT * FROM t ORDER BY a §',
        'SELECT * FROM t FOR UPDATE OF §',
        'SELECT 1 UNION SELECT 2 §',
        'TABLE §',
        'VALUES ROW(§)',
        'WITH § AS (SELECT 1) SELECT 1',
        'WITH RECURSIVE §(§) AS (SELECT 1) SELECT * FROM §',
    ];

    public function testParserAgreesWithServer(): void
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
        $pdo->exec("SET SESSION sql_mode = ''");
        $serverVersion = self::fetchStrings($pdo, 'SELECT VERSION()');
        self::assertCount(1, $serverVersion);
        $parser = new MySqlParser(new ParserOptions($serverVersion[0]));

        $keywords = self::fetchStrings($pdo, 'SELECT word FROM information_schema.keywords ORDER BY word');
        self::assertGreaterThan(600, count($keywords));
        $differences = [];

        foreach ([...$keywords, ...self::FUNCTION_NAMES] as $word) {
            foreach (self::provideStatements(strtolower($word)) as $sql) {
                $serverError = self::isServerSyntaxError($pdo, $sql);
                $parserError = self::getParserError($parser, $sql);

                if ($serverError !== ($parserError !== null)) {
                    $differences[] = $sql . "\n    " . ($parserError ?? 'only the server rejects it');
                }
            }
        }

        self::assertSame([], $differences);
    }

    /**
     * @return iterable<string>
     */
    private static function provideStatements(string $word): iterable
    {
        foreach (self::STATEMENTS as $statement) {
            $parts = explode('§', $statement);
            for ($place = 1; $place < count($parts); $place++) {
                yield implode('x', array_slice($parts, 0, $place)) . $word . implode('x', array_slice($parts, $place));
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function fetchStrings(
        PDO $pdo,
        string $sql,
    ): array
    {
        $statement = $pdo->query($sql);
        self::assertInstanceOf(PDOStatement::class, $statement);

        return array_values(array_filter($statement->fetchAll(PDO::FETCH_COLUMN), is_string(...)));
    }

    private static function isServerSyntaxError(
        PDO $pdo,
        string $sql,
    ): bool
    {
        try {
            $pdo->prepare($sql);

            return false;
        } catch (PDOException $e) {
            return ServerErrors::getCode($e) === ServerErrors::PARSE_ERROR;
        }
    }

    private static function getParserError(
        MySqlParser $parser,
        string $sql,
    ): ?string
    {
        try {
            $parser->parse($sql);

            return null;
        } catch (SqlSyntaxException $e) {
            return $e->getMessage();
        }
    }

    private static function getEnv(
        string $name,
        string $default,
    ): string
    {
        $value = getenv($name);

        return $value === false ? $default : $value;
    }

}
