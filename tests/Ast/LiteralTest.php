<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParserTests\StatementFile;
use ShipMonk\MySqlParserTests\TestParser;
use function preg_match;

final class LiteralTest extends TestCase
{

    #[DataProvider('provideLiterals')]
    public function testLiteral(
        string $sql,
        LiteralType $type,
        string $value,
        ?string $charset,
    ): void
    {
        $parser = TestParser::create();
        $statements = [
            $parser->parseSingleStatement("SELECT {$sql}"),
            $parser->parseSingleStatement("CREATE TABLE t (a INT DEFAULT {$sql})"), // the grammar of a default value is a separate one
        ];

        foreach ($statements as $statement) {
            $literals = $statement->find(Literal::class);

            self::assertCount(1, $literals);
            self::assertSame($type, $literals[0]->type);
            self::assertSame($value, $literals[0]->value);
            self::assertSame($charset, $literals[0]->charset);
            self::assertSame($sql, $literals[0]->getSql());
        }
    }

    public function testOnlyIntroducerAndNationalStringGiveCharset(): void
    {
        foreach (StatementFile::provideAccepted() as [$sql, $sqlMode]) {
            foreach (TestParser::create($sqlMode)->parse($sql) as $statement) {
                foreach ($statement->find(Literal::class) as $literal) {
                    $hasCharset = preg_match('~^(_\w|N[\'"])~i', $literal->getSql()) === 1;
                    self::assertSame($hasCharset, $literal->charset !== null, "{$literal->getSql()} in {$sql}");
                }
            }
        }
    }

    /**
     * @return iterable<string, array{string, LiteralType, string, string|null}>
     */
    public static function provideLiterals(): iterable
    {
        yield 'string' => ["'a'", LiteralType::String, 'a', null];
        yield 'introducer' => ["_latin1'a'", LiteralType::String, 'a', 'latin1'];
        yield 'introducer in upper case' => ["_UTF8MB4 'a' 'b'", LiteralType::String, 'ab', 'utf8mb4'];
        yield 'national string' => ["N'a'", LiteralType::String, 'a', 'utf8mb3'];
        yield 'national string in lower case' => ["n'a' 'b'", LiteralType::String, 'ab', 'utf8mb3'];
        yield 'hexadecimal' => ['0x41', LiteralType::Hexadecimal, '0x41', null];
        yield 'hexadecimal with an introducer' => ["_binary X'41'", LiteralType::Hexadecimal, "X'41'", 'binary'];
        yield 'bit' => ["b'01'", LiteralType::Bit, "b'01'", null];
        yield 'bit with an introducer' => ["_latin1 b'01'", LiteralType::Bit, "b'01'", 'latin1'];
        yield 'date' => ["DATE '2020-01-01'", LiteralType::Date, '2020-01-01', null];
        yield 'time' => ["time '10:00:00'", LiteralType::Time, '10:00:00', null];
        yield 'timestamp' => ['TIMESTAMP "2020-01-01 10:00:00"', LiteralType::Timestamp, '2020-01-01 10:00:00', null];
    }

}
