<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Lexer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Lexer\Lexer;
use ShipMonk\MySqlParser\Lexer\Token;
use ShipMonk\MySqlParser\Lexer\TokenType;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\SqlSyntaxException;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;
use function range;
use function strlen;
use function strtoupper;

/**
 * Each expectation follows MySQL 8.0.40: where the split of the text changes what the server does,
 * the server decided the expected tokens.
 *
 * A token is written as `Type text @offset`, followed by `{upper}` when the upper-case text is not the text itself.
 * `{}` marks a word that is only a name: it is directly after a dot or directly before `.name`.
 */
final class LexerTest extends TestCase
{

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideNumbers')]
    #[DataProvider('provideStrings')]
    #[DataProvider('provideQuotedIdentifiers')]
    #[DataProvider('provideComments')]
    #[DataProvider('provideVersionComments')]
    #[DataProvider('provideOptimizerHints')]
    #[DataProvider('provideSymbols')]
    #[DataProvider('provideWhitespace')]
    #[DataProvider('providePlaceholders')]
    #[DataProvider('provideNames')]
    public function testTokens(
        string $sql,
        array $expected,
    ): void
    {
        $tokens = (new Lexer(TestParser::createOptions()))->tokenize($sql);

        self::assertSame([...$expected, 'End  @' . strlen($sql)], array_map(self::describe(...), $tokens));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideNumbers(): iterable
    {
        yield 'number: integer' => ['42', ['Integer 42 @0']];
        yield 'number: after a quoted name' => ['`a`.5', ['QuotedIdentifier `a` @0', 'Decimal .5 @3']];
        yield 'number: name after a word' => ['a.5', ['Word a @0 {}', 'Symbol . @1', 'Word 5 @2 {}']];
        yield 'number: leading zeros' => ['0042', ['Integer 0042 @0']];
        yield 'number: integer above the unsigned 64-bit range' => ['18446744073709551616', ['Decimal 18446744073709551616 @0']];
        yield 'number: more digits than the unsigned 64-bit range' => ['123456789012345678901234567890', ['Decimal 123456789012345678901234567890 @0']];
        yield 'number: largest integer' => ['18446744073709551615', ['Integer 18446744073709551615 @0']];
        yield 'number: largest integer with leading zeros' => ['00018446744073709551615', ['Integer 00018446744073709551615 @0']];
        yield 'number: decimal' => ['4.25', ['Decimal 4.25 @0']];
        yield 'number: decimal without fraction digits' => ['4.', ['Decimal 4. @0']];
        yield 'number: decimal without integer digits' => ['.25', ['Decimal .25 @0']];
        yield 'number: two decimal points' => ['4.2.5', ['Decimal 4.2 @0', 'Decimal .5 @3']];
        yield 'number: float' => ['3e2', ['Float 3e2 @0']];
        yield 'number: float with an upper-case exponent and a sign' => ['3E+2 3e-02', ['Float 3E+2 @0', 'Float 3e-02 @5']];
        yield 'number: float with a decimal point' => ['3.e2 .3e1 3.5E-1', ['Float 3.e2 @0', 'Float .3e1 @5', 'Float 3.5E-1 @10']];
        yield 'number: float followed by a decimal' => ['3e2.5', ['Float 3e2 @0', 'Decimal .5 @3']];
        yield 'number: float followed by letters' => ['1e1x 2e2e', ['Float 1e1 @0', 'Word x @3 {X}', 'Float 2e2 @5', 'Word e @8 {E}']];
        yield 'number: float followed by a keyword' => ['5e1AND', ['Float 5e1 @0', 'Word AND @3']];
        yield 'number: float followed by a multibyte letter' => ['5e1é', ['Float 5e1 @0', 'Word é @3']];
        yield 'number: exponent without digits is a name' => ['7e', ['Word 7e @0 {7E}']];
        yield 'number: exponent sign without digits' => ['7e+ 1', ['Word 7e @0 {7E}', 'Symbol + @2', 'Integer 1 @4']];
        yield 'number: digits followed by letters are a name' => ['12abc', ['Word 12abc @0 {12ABC}']];
        yield 'number: digits with an underscore are a name' => ['1_000', ['Word 1_000 @0']];
        yield 'number: digits with a dollar sign are a name' => ['9$ $9', ['Word 9$ @0', 'Word $9 @3']];
        yield 'number: decimal followed by letters' => ['2.5kg', ['Decimal 2.5 @0', 'Word kg @3 {KG}']];
        yield 'number: float followed by letters after a decimal point' => ['2.5e1m', ['Float 2.5e1 @0', 'Word m @5 {M}']];
        yield 'number: hexadecimal number' => ['0x1F 0xab', ['HexLiteral 0x1F @0', 'HexLiteral 0xab @5']];
        yield 'number: hexadecimal number needs a lower-case x' => ['0X1F', ['Word 0X1F @0']];
        yield 'number: hexadecimal prefix without digits is a name' => ['0x', ['Word 0x @0 {0X}']];
        yield 'number: hexadecimal prefix with a letter that is not a digit' => ['0x1z', ['Word 0x1z @0 {0X1Z}']];
        yield 'number: hexadecimal number that looks like a float' => ['0x2e3', ['HexLiteral 0x2e3 @0']];
        yield 'number: bit number' => ['0b101', ['BitLiteral 0b101 @0']];
        yield 'number: bit number needs a lower-case b' => ['0B101', ['Word 0B101 @0']];
        yield 'number: bit prefix with a digit that is not a bit' => ['0b12', ['Word 0b12 @0 {0B12}']];
        yield 'number: quoted hexadecimal' => ["x'4a' X''", ["HexLiteral x'4a' @0", "HexLiteral X'' @6"]];
        yield 'number: quoted bit' => ["b'10' B''", ["BitLiteral b'10' @0", "BitLiteral B'' @6"]];
        yield 'number: quoted hexadecimal ends at the next quote' => ["x'4a''4b'", ["HexLiteral x'4a' @0", "String '4b' @5"]];
        yield 'number: quoted bit ends at the next quote' => ["b'1''0'", ["BitLiteral b'1' @0", "String '0' @4"]];
        yield 'number: hexadecimal followed by letters' => ["x'4a'kg", ["HexLiteral x'4a' @0", 'Word kg @5 {KG}']];
        yield 'number: minus signs are symbols' => ['6-3 6--3', ['Integer 6 @0', 'Symbol - @1', 'Integer 3 @2', 'Integer 6 @4', 'Symbol - @5', 'Symbol - @6', 'Integer 3 @7']];
        yield 'number: number-like name after a dot' => ['t.2e1', ['Word t @0 {}', 'Symbol . @1', 'Word 2e1 @2 {}']];
        yield 'number: decimal after a space and a name' => ['t .5', ['Word t @0 {T}', 'Decimal .5 @2']];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideStrings(): iterable
    {
        yield 'string: single quotes' => ["'abc'", ["String 'abc' @0"]];
        yield 'string: double quotes' => ['"abc"', ['String "abc" @0']];
        yield 'string: empty' => ["''", ["String '' @0"]];
        yield 'string: doubled quote' => ["'it''s'", ["String 'it''s' @0"]];
        yield 'string: doubled double quote' => ['"say ""hi"""', ['String "say ""hi""" @0']];
        yield 'string: other quote inside' => ["'a\"b' \"a'b\"", ["String 'a\"b' @0", "String \"a'b\" @6"]];
        yield 'string: escaped quote' => ["'it\\'s'", ["String 'it\\'s' @0"]];
        yield 'string: escaped backslash before the closing quote' => ["'dir\\\\'", ["String 'dir\\\\' @0"]];
        yield 'string: escaped backslash and escaped quote' => ["'a\\\\\\''", ["String 'a\\\\\\'' @0"]];
        yield 'string: all escapes' => ["'\\0\\b\\n\\r\\t\\Z\\\\\\%\\_\\x'", ["String '\\0\\b\\n\\r\\t\\Z\\\\\\%\\_\\x' @0"]];
        yield 'string: line break inside' => ["'one\ntwo'", ["String 'one\ntwo' @0"]];
        yield 'string: adjacent strings' => ["'a' 'b'\"c\"", ["String 'a' @0", "String 'b' @4", 'String "c" @7']];
        yield 'string: adjacent strings with a comment between' => ["'a'/* x */'b'", ["String 'a' @0", "String 'b' @10"]];
        yield 'string: national string' => ["N'abc' n'it''s'", ["NationalString N'abc' @0", "NationalString n'it''s' @7"]];
        yield 'string: national prefix with a space' => ["N 'abc'", ['Word N @0', "String 'abc' @2"]];
        yield 'string: introducer' => ["_utf8mb4'a'", ['Word _utf8mb4 @0 {_UTF8MB4}', "String 'a' @8"]];
        yield 'string: introducer with a space' => ["_latin1 'a'", ['Word _latin1 @0 {_LATIN1}', "String 'a' @8"]];
        yield 'string: introducer with a comment' => ["_binary/**/'a'", ['Word _binary @0 {_BINARY}', "String 'a' @11"]];
        yield 'string: introducer before a hexadecimal number' => ['_binary 0x41', ['Word _binary @0 {_BINARY}', 'HexLiteral 0x41 @8']];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideQuotedIdentifiers(): iterable
    {
        yield 'quoted identifier: quoted identifier' => ['`order`', ['QuotedIdentifier `order` @0']];
        yield 'quoted identifier: doubled backtick' => ['`a``b`', ['QuotedIdentifier `a``b` @0']];
        yield 'quoted identifier: empty' => ['``', ['QuotedIdentifier `` @0']];
        yield 'quoted identifier: space and backslash inside' => ['`a b\\`', ['QuotedIdentifier `a b\\` @0']];
        yield 'quoted identifier: multibyte characters' => ['`žluť`', ['QuotedIdentifier `žluť` @0']];
        yield 'quoted identifier: followed by a dot' => ['`s`.`t`', ['QuotedIdentifier `s` @0', 'Symbol . @3', 'QuotedIdentifier `t` @4']];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideComments(): iterable
    {
        yield 'comment: double dash and a space' => ["1 -- note\n2", ['Integer 1 @0', 'Integer 2 @10']];
        yield 'comment: double dash and a tab' => ["1 --\tnote\n2", ['Integer 1 @0', 'Integer 2 @10']];
        yield 'comment: double dash and a line break' => ["1 --\n2", ['Integer 1 @0', 'Integer 2 @5']];
        yield 'comment: double dash and a Windows line break' => ["1 --\r\n2", ['Integer 1 @0', 'Integer 2 @6']];
        yield 'comment: double dash at the end' => ['1 --', ['Integer 1 @0']];
        yield 'comment: double dash and a control character' => ["1 --\x01x\n2", ['Integer 1 @0', 'Integer 2 @7']];
        yield 'comment: double dash and the delete character' => ["1 --\x7Fx\n2", ['Integer 1 @0', 'Integer 2 @7']];
        yield 'comment: double dash without a space is two minus signs' => ['1 --2', ['Integer 1 @0', 'Symbol - @2', 'Symbol - @3', 'Integer 2 @4']];
        yield 'comment: hash' => ["1 # note\n2", ['Integer 1 @0', 'Integer 2 @9']];
        yield 'comment: hash directly after a token' => ['1#note', ['Integer 1 @0']];
        yield 'comment: block' => ['1 /* note */ 2', ['Integer 1 @0', 'Integer 2 @13']];
        yield 'comment: empty block' => ['1/**/2', ['Integer 1 @0', 'Integer 2 @5']];
        yield 'comment: block with more asterisks' => ['1 /*** note ***/ 2', ['Integer 1 @0', 'Integer 2 @17']];
        yield 'comment: block with a line break' => ["1 /* a\nb */ 2", ['Integer 1 @0', 'Integer 2 @12']];
        yield 'comment: block is not nested' => ['1 /* a /* b */ 2', ['Integer 1 @0', 'Integer 2 @15']];
        yield 'comment: end of a block after a block' => ['1 /* a /* b */ */', ['Integer 1 @0', 'Symbol * @15', 'Symbol / @16']];
        yield 'comment: comment start inside a string' => ["'-- /* #'", ["String '-- /* #' @0"]];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideVersionComments(): iterable
    {
        yield 'version comment: without a version' => ['1 /*! + 2 */', ['Integer 1 @0', 'Symbol + @6', 'Integer 2 @8']];
        yield 'version comment: older version' => ['1 /*!50700 + 2 */', ['Integer 1 @0', 'Symbol + @11', 'Integer 2 @13']];
        yield 'version comment: version directly followed by a token' => ['1 /*!80000+2*/', ['Integer 1 @0', 'Symbol + @10', 'Integer 2 @11']];
        yield 'version comment: newer version is skipped' => ['1 /*!90000 + 2 */', ['Integer 1 @0']];
        yield 'version comment: empty' => ['1 /*!80000*/', ['Integer 1 @0']];
        yield 'version comment: current version' => ['1 /*!80040 + 2 */', ['Integer 1 @0', 'Symbol + @11', 'Integer 2 @13']];
        yield 'version comment: next version is skipped' => ['1 /*!80041 + 2 */', ['Integer 1 @0']];
        yield 'version comment: sixth digit is a number' => ['1 /*!800000 */', ['Integer 1 @0', 'Integer 0 @10']];
        yield 'version comment: sixth digit after a newer version' => ['1 /*!999999 */', ['Integer 1 @0']];
        yield 'version comment: four digits are not a version' => ['1 /*!8000 */', ['Integer 1 @0', 'Integer 8000 @5']];
        yield 'version comment: block comment inside' => ['1 /*!80000 + /* x */ 2 */', ['Integer 1 @0', 'Symbol + @11', 'Integer 2 @21']];
        yield 'version comment: block comment inside a skipped one' => ['1 /*!90000 /* x */ + 2 */ + 3', ['Integer 1 @0', 'Symbol + @26', 'Integer 3 @28']];
        yield 'version comment: end of a comment after a version comment' => ['1 /*!80000 2 */ */', ['Integer 1 @0', 'Integer 2 @11', 'Symbol * @16', 'Symbol / @17']];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideOptimizerHints(): iterable
    {
        foreach (['SELECT', 'insert', 'Replace', 'UPDATE', 'DELETE'] as $keyword) {
            $offset = strlen($keyword) + 1;
            yield "hint: after {$keyword}" => [
                "{$keyword} /*+ BKA(t) */",
                ["Word {$keyword} @0" . ($keyword === strtoupper($keyword) ? '' : ' {' . strtoupper($keyword) . '}'), "OptimizerHint /*+ BKA(t) */ @{$offset}"],
            ];
        }

        yield 'hint: after a plain comment' => ['SELECT /* a */ /*+ BKA(t) */ 1', ['Word SELECT @0', 'OptimizerHint /*+ BKA(t) */ @15', 'Integer 1 @29']];
        yield 'hint: inside a version comment' => ['SELECT /*!80000 /*+ BKA(t) */ */ 1', ['Word SELECT @0', 'OptimizerHint /*+ BKA(t) */ @16', 'Integer 1 @33']];
        yield 'hint: at the start is a comment' => ['/*+ BKA(t) */ SELECT', ['Word SELECT @14']];
        yield 'hint: after another keyword is a comment' => ['CREATE /*+ BKA(t) */ TABLE', ['Word CREATE @0', 'Word TABLE @21']];
        yield 'hint: after an expression is a comment' => ['SELECT 1 /*+ BKA(t) */', ['Word SELECT @0', 'Integer 1 @7']];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideSymbols(): iterable
    {
        foreach (['<=>', '->>', '<=', '>=', '<>', '!=', '<<', '>>', ':=', '||', '&&', '->'] as $symbol) {
            yield "symbol: {$symbol}" => ["a{$symbol}b", ['Word a @0 {A}', "Symbol {$symbol} @1", 'Word b @' . (1 + strlen($symbol)) . ' {B}']];
        }

        yield 'symbol: one-character symbols' => ['( ) [ ] , ; . + - * / % = < > ! ~ ^ | & { }', array_map(
            static fn (string $symbol, int $index): string => "Symbol {$symbol} @" . ($index * 2),
            ['(', ')', '[', ']', ',', ';', '.', '+', '-', '*', '/', '%', '=', '<', '>', '!', '~', '^', '|', '&', '{', '}'],
            range(0, 21),
        )];
        yield 'symbol: longest symbol first' => ['>==', ['Symbol >= @0', 'Symbol = @2']];
        yield 'symbol: < does not join a third <' => ['<=<', ['Symbol <= @0', 'Symbol < @2']];
        yield 'symbol: two ! are one' => ['!!!a', ['Symbol !! @0 {!}', 'Symbol ! @2', 'Word a @3 {A}']];
        yield 'symbol: ! joins < and >' => ['!<!>a', ['Symbol !< @0 {!}', 'Symbol !> @2 {!}', 'Word a @4 {A}']];
        yield 'symbol: ! after an operator' => ['a>=!b<=>!c', ['Word a @0 {A}', 'Symbol >= @1', 'Symbol ! @3', 'Word b @4 {B}', 'Symbol <=> @5', 'Symbol ! @8', 'Word c @9 {C}']];
        yield 'symbol: three bars' => ['|||', ['Symbol || @0', 'Symbol | @2']];
        yield 'symbol: three ampersands' => ['&&&', ['Symbol && @0', 'Symbol & @2']];
        yield 'symbol: arrow with a space' => ['-> >', ['Symbol -> @0', 'Symbol > @3']];
        yield 'symbol: assignment with a space' => [': =', ['Symbol : @0', 'Symbol = @2']];
        yield 'symbol: symbols with a space are separate' => ['< =', ['Symbol < @0', 'Symbol = @2']];
        yield 'symbol: unary operators' => ['!~-1', ['Symbol ! @0', 'Symbol ~ @1', 'Symbol - @2', 'Integer 1 @3']];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideWhitespace(): iterable
    {
        yield 'whitespace: space, tab, line break, carriage return, form feed and vertical tab' => ["1 \t\n\r\f\x0B2", ['Integer 1 @0', 'Integer 2 @7']];
        yield 'whitespace: no-break space is a name character' => ["a\u{A0}b", ["Word a\u{A0}b @0 {A\u{A0}B}"]];
        yield 'whitespace: multibyte name' => ['čaj', ['Word čaj @0 {čAJ}']];
        yield 'whitespace: NUL byte at the end' => ["1\0", ['Integer 1 @0']];
        yield 'whitespace: NUL byte before whitespace and a semicolon' => ["1\0 ;\n", ['Integer 1 @0', 'Symbol ; @3']];
        yield 'whitespace: NUL byte inside a string' => ["'a\0b'", ["String 'a\0b' @0"]];
        yield 'whitespace: NUL byte inside a block comment' => ["1 /* \0 */", ['Integer 1 @0']];
        yield 'whitespace: NUL byte at the end of a line comment' => ["1 # a\0", ['Integer 1 @0']];
        yield 'whitespace: only whitespace' => [" \n\t", []];
        yield 'whitespace: empty text' => ['', []];
        yield 'whitespace: only a comment' => ['/* a */ -- b', []];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function providePlaceholders(): iterable
    {
        yield 'placeholder: positional' => ['? + ?', ['Placeholder ? @0', 'Symbol + @2', 'Placeholder ? @4']];
        yield 'placeholder: positional before a symbol' => ['?+(?)', ['Placeholder ? @0', 'Symbol + @1', 'Symbol ( @2', 'Placeholder ? @3', 'Symbol ) @4']];
        yield 'placeholder: positional before a quote' => ["?'a'", ['Placeholder ? @0', "String 'a' @1"]];
        yield 'placeholder: named' => [':id :_a :A_b9', ['Placeholder :id @0', 'Placeholder :_a @4', 'Placeholder :A_b9 @8']];
        yield 'placeholder: named in parentheses' => ['(:id)', ['Symbol ( @0', 'Placeholder :id @1', 'Symbol ) @4']];
        yield 'placeholder: named after a string' => ["'x':id", ["String 'x' @0", 'Placeholder :id @3']];
        yield 'placeholder: named ends at a dot' => [':a.b', ['Placeholder :a @0', 'Symbol . @2', 'Word b @3 {}']];
        yield 'placeholder: colon and a digit' => [':1', ['Symbol : @0', 'Integer 1 @1']];
        yield 'placeholder: colon alone' => [':', ['Symbol : @0']];
        yield 'placeholder: label of a stored program' => ['lbl:BEGIN', ['Word lbl @0 {LBL}', 'Symbol : @3', 'Word BEGIN @4']];
        yield 'placeholder: colon after a quoted name' => ['`l`:x', ['QuotedIdentifier `l` @0', 'Symbol : @3', 'Word x @4 {X}']];
        yield 'placeholder: colon after a number' => ['1:x', ['Integer 1 @0', 'Symbol : @1', 'Word x @2 {X}']];
        yield 'placeholder: double colon' => ['::x', ['Symbol : @0', 'Symbol : @1', 'Word x @2 {X}']];
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideNames(): iterable
    {
        yield 'name: keyword' => ['select', ['Word select @0 {SELECT}']];
        yield 'name: synonym has the main word' => ['Integer', ['Word Integer @0 {INT}']];
        yield 'name: keyword directly after a dot is a name' => ['t.select', ['Word t @0 {}', 'Symbol . @1', 'Word select @2 {}']];
        yield 'name: keyword before a dot is a name' => ['select.t', ['Word select @0 {}', 'Symbol . @6', 'Word t @7 {}']];
        yield 'name: keyword after a space and a dot' => ['t .select', ['Word t @0 {T}', 'Symbol . @2', 'Word select @3 {}']];
        yield 'name: keyword after a dot and a space is a keyword' => ['t. select', ['Word t @0 {T}', 'Symbol . @1', 'Word select @3 {SELECT}']];
        yield 'name: name before a dot and a space' => ['t . u', ['Word t @0 {T}', 'Symbol . @2', 'Word u @4 {U}']];
        yield 'name: three parts' => ['s.t.c', ['Word s @0 {}', 'Symbol . @1', 'Word t @2 {}', 'Symbol . @3', 'Word c @4 {}']];
        yield 'name: quoted name before a dot' => ['`s`.select', ['QuotedIdentifier `s` @0', 'Symbol . @3', 'Word select @4 {}']];
    }

    public function testFragmentCanEndInsideVersionComment(): void
    {
        $tokens = (new Lexer(TestParser::createOptions()))->tokenize('1 /*!80000 + 2', isFragment: true);

        self::assertSame(['Integer 1 @0', 'Symbol + @11', 'Integer 2 @13', 'End  @14'], array_map(self::describe(...), $tokens));
    }

    public function testDoubleQuotesDelimitIdentifierWithAnsiQuotes(): void
    {
        $lexer = new Lexer(new ParserOptions(TestParser::SERVER_VERSION, ansiQuotes: true));

        self::assertSame(
            ['QuotedIdentifier "a""\\" @0', 'QuotedIdentifier "l" @7', 'Symbol : @10', 'Word BEGIN @11', 'End  @16'],
            array_map(self::describe(...), $lexer->tokenize('"a""\\" "l":BEGIN')),
        );
    }

    #[DataProvider('provideErrors')]
    public function testError(
        string $sql,
        string $message,
    ): void
    {
        try {
            (new Lexer(TestParser::createOptions()))->tokenize($sql);
        } catch (SqlSyntaxException $e) {
            self::assertSame($message, $e->getMessage());

            return;
        }

        self::fail('The lexer accepted the text.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'NUL byte in a quoted identifier' => ["SELECT `a\0b`", "Syntax error near '`a\0b`' at line 1, column 8: NUL byte in a quoted identifier."];
        foreach (['=!', '==', '=<', '=>', '<!', '><', '>!', '<=!', '<==', '<<=', '<<!', '<>='] as $operator) {
            yield "unknown operator {$operator}" => ["a {$operator}b", "Syntax error near '{$operator}b' at line 1, column 3: unknown operator."];
        }
        yield 'unterminated string' => ["SELECT 'abc", "Syntax error near ''abc' at line 1, column 8: unterminated string."];
        yield 'string that ends with an escaped quote' => ["SELECT 'abc\\'", "Syntax error near ''abc\\'' at line 1, column 8: unterminated string."];
        yield 'unterminated double-quoted string' => ['SELECT "a""', "Syntax error near '\"a\"\"' at line 1, column 8: unterminated string."];
        yield 'unterminated quoted identifier' => ['SELECT `a', "Syntax error near '`a' at line 1, column 8: unterminated quoted identifier."];
        yield 'unterminated comment' => ['SELECT 1 /* a', 'Syntax error end of input at line 1, column 14: unterminated comment.'];
        yield 'unterminated skipped version comment' => ['SELECT 1 /*!90000 a', 'Syntax error end of input at line 1, column 20: unterminated comment.'];
        yield 'unterminated version comment that runs' => ['SELECT 1 /*!80000 + 1', 'Syntax error end of input at line 1, column 22: unterminated comment.'];
        yield 'unterminated version comment without a version' => ['SELECT 1 /*! + 1', 'Syntax error end of input at line 1, column 17: unterminated comment.'];
        yield 'unterminated optimizer hint' => ['SELECT /*+ a', 'Syntax error end of input at line 1, column 13: unterminated comment.'];
        yield 'unterminated quoted hexadecimal' => ["SELECT x'4a", "Syntax error near ''4a' at line 1, column 9: unterminated string."];
        yield 'backslash in a quoted hexadecimal' => ["SELECT x'4\\a'", "Syntax error near 'x'4\\a'' at line 1, column 8: invalid hexadecimal literal."];
        yield 'odd number of hexadecimal digits' => ["SELECT x'abc'", "Syntax error near 'x'abc'' at line 1, column 8: invalid hexadecimal literal."];
        yield 'letter in a hexadecimal string' => ["SELECT x'zz'", "Syntax error near 'x'zz'' at line 1, column 8: invalid hexadecimal literal."];
        yield 'digit in a bit string' => ["SELECT b'012'", "Syntax error near 'b'012'' at line 1, column 8: invalid bit literal."];
        yield 'exponent without digits after a decimal point' => ['SELECT 2.5e', "Syntax error near '2.5e' at line 1, column 8: invalid number."];
        yield 'exponent sign without digits after a decimal point' => ['SELECT .5e+x', "Syntax error near '.5e+x' at line 1, column 8: invalid number."];
        yield 'exponent letter after a decimal point' => ['SELECT 2.ex', "Syntax error near '2.ex' at line 1, column 8: invalid number."];
        yield 'NUL byte before a token' => ["SELECT\0 1", "Syntax error near '\0 1' at line 1, column 7: unexpected character."];
        yield 'NUL byte before a line comment' => ["SELECT 1\0 -- a", "Syntax error near '\0 -- a' at line 1, column 9: unexpected character."];
        yield 'NUL byte before a block comment' => ["SELECT 1\0 /* a */", "Syntax error near '\0 /* a */' at line 1, column 9: unexpected character."];
        yield 'second NUL byte' => ["SELECT 1\0\0", "Syntax error near '\0\0' at line 1, column 9: unexpected character."];
        yield 'NUL byte ends a line comment' => ["SELECT 1 # a\0b", "Syntax error near '\0b' at line 1, column 13: unexpected character."];
        yield 'name directly after a positional placeholder' => ['SELECT ?AND 1', "Syntax error near 'AND 1' at line 1, column 9: unexpected character."];
        yield 'digit directly after a positional placeholder' => ['SELECT ?1', "Syntax error near '1' at line 1, column 9: unexpected character."];
        yield 'control character' => ["SELECT\x1F1", "Syntax error near '\x1F1' at line 1, column 7: unexpected character."];
        yield 'error position on a later line' => ["SELECT 1\nFROM t\nWHERE 'a", "Syntax error near ''a' at line 3, column 7: unterminated string."];
    }

    private static function describe(Token $token): string
    {
        $result = "{$token->type->name} {$token->text} @{$token->offset}";
        if ($token->type !== TokenType::Word && $token->type !== TokenType::Symbol) {
            return $result;
        }
        if ($token->upper === '') {
            return $result . ' {}';
        }

        return $token->upper === $token->text ? $result : $result . " {{$token->upper}}";
    }

}
