<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AlterColumn;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\LiteralType;
use ShipMonk\MySqlParser\Ast\QualifiedName;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\Printer\SqlPrinter;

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
        $parser = new MySqlParser();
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

    public function testPrinterDoesNotDropCharsetOfHandBuiltLiteral(): void
    {
        $setDefault = new AlterColumn('a', setDefault: new Literal(LiteralType::String, 'x', 'latin1'), dropDefault: false, visible: null);
        $statement = new AlterTableStatement(new QualifiedName(null, 't'), [$setDefault], [], null, null, null, null, false);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('that the parser did not create');

        (new SqlPrinter())->print($statement);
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
