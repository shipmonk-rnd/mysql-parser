# Parser options

`ParserOptions` holds the server settings that change how MySQL 8.0 reads SQL text. The server version is required. The flags are off by default, as in the default `sql_mode` of the server.

```php
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;

$parser = new MySqlParser(new ParserOptions(
    '8.0.40',
    ansiQuotes: true,
    pipesAsConcat: false,
    noBackslashEscapes: false,
    highNotPrecedence: false,
    ignoreSpace: false,
));
```

Use named arguments for the flags. The order of the flags is not a part of the API, and a new version can add an option.

## Options from the connection

`fromSqlMode()` takes the results of `SELECT VERSION()` and `SELECT @@sql_mode`.

```php
use ShipMonk\MySqlParser\ParserOptions;

[$serverVersion, $sqlMode] = $pdo->query('SELECT VERSION(), @@sql_mode')->fetch(PDO::FETCH_NUM);
$options = ParserOptions::fromSqlMode($serverVersion, $sqlMode);
```

- `ANSI` turns on `ansiQuotes`, `pipesAsConcat` and `ignoreSpace`. `TRADITIONAL` turns on no option.
- Modes that do not change the parsing have no effect, for example `STRICT_TRANS_TABLES`.
- A name that MySQL 8.0 does not know causes a `LogicException`.
- The letter case is not important. Spaces around a name are not important here, but the server rejects a space before a name.

## SET sql_mode in the text

The options are valid for the whole text. A `SET sql_mode = ...` in the text does not change them, but the server reads the next statements with the new mode. For such a text, split it at the `SET` statement and parse each part with its own options.

## serverVersion

The version is `8.0.x`. It can have a suffix, for example `8.0.40-log`. Other versions cause a `LogicException`. For MySQL 8.4 or later, give `8.0.40`: the parser then reads the SQL as MySQL 8.0.40 does.

The version decides if the parser reads the content of a version comment. With `8.0.22`, `/*!80023 INVISIBLE */` is a comment. With `8.0.23`, it is a part of the statement.

The version does not change other syntax. The parser uses the grammar and the reserved words of MySQL 8.0.40, also for an older version. For example, MySQL 8.0.22 accepts `CREATE TABLE intersect (a INT)`, but the parser rejects it, because `INTERSECT` is a reserved word in 8.0.40.

## ansiQuotes

Double quotes delimit an identifier, not a string.

| SQL | Without `ansiQuotes` | With `ansiQuotes` |
|---|---|---|
| `SELECT "a"` | `Literal` | `Identifier` |
| `SELECT 'a' "b"` | the string `ab` | the string `a` with the alias `b` |
| `SELECT "t"."a" FROM "t"` | error | column `a` of the table `t` |
| `CREATE TABLE t (a INT COMMENT "x")` | comment `x` | error |

## pipesAsConcat

`||` concatenates strings. It is a `BinaryOperation` with `BinaryOperator::Concat`. Without the option, `||` is `BinaryOperator::Or`.

The precedence also changes. The concatenation binds stronger than `^`, `*` and `+`, but not as strong as `!`, the unary `-` and `COLLATE`: `a * b || c` is `a * (b || c)`, and `-a || b` is `(-a) || b`.

## noBackslashEscapes

A backslash in a string is a plain character: `'\'` is a complete string, and `'a\nb'` has four characters. A quote in a string must be doubled. This option also changes quoted names that can be strings, for example `@'name'` and `'user'@'host'`.

## highNotPrecedence

`NOT` binds as strong as `!`. The operator in the tree is `UnaryOperator::Not` in both cases.

| SQL | Without `highNotPrecedence` | With `highNotPrecedence` |
|---|---|---|
| `NOT a BETWEEN b AND c` | `NOT (a BETWEEN b AND c)` | `(NOT a) BETWEEN b AND c` |
| `NOT a = b` | `NOT (a = b)` | `(NOT a) = b` |
| `a = NOT b` | error | `a = (NOT b)` |

With this mode, MySQL 8.0 rejects `NOT ENFORCED` and `ON COMPLETION NOT PRESERVE`. The parser does the same.

## ignoreSpace

Whitespace can be between the name of a built-in function and `(`. The option is important for these names only:

`BIT_AND`, `BIT_OR`, `BIT_XOR`, `CAST`, `COUNT`, `CURDATE`, `CURTIME`, `DATE_ADD`, `DATE_SUB`, `EXTRACT`, `GROUP_CONCAT`, `JSON_ARRAYAGG`, `JSON_OBJECTAGG`, `MAX`, `MID`, `MIN`, `NOW`, `POSITION`, `STD`, `STDDEV`, `STDDEV_POP`, `STDDEV_SAMP`, `ST_COLLECT`, `SUBSTR`, `SUBSTRING`, `SUM`, `SYSDATE`, `TRIM`, `VARIANCE`, `VAR_POP`, `VAR_SAMP`, and also `ADDDATE`, `SUBDATE`, `SESSION_USER` and `SYSTEM_USER`.

| SQL | Without `ignoreSpace` | With `ignoreSpace` |
|---|---|---|
| `SELECT COUNT (*) FROM t` | error | `PlainAggregateFunctionCall` |
| `SELECT COUNT (a) FROM t` | `PlainFunctionCall`, a stored function | `PlainAggregateFunctionCall` |
| `CREATE TABLE count (a INT)` | table `count` | error, the name needs quotes |
| `SELECT count FROM t` | column `count` | column `count` |

A comment between the name and `(` does not count as whitespace: `COUNT /* all */ (a)` calls a stored function with both settings.

## Printer

The printer takes the options from the parsed nodes of the statement, thus `new SqlPrinter()` prints each parsed statement. The printed text is valid with the same options. One printer can print statements with different options.

A new statement uses the options of its parsed parts. If the statement has no parsed part, give the options to the printer. `printName()` and `printString()` also need them:

```php
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\Printer\SqlPrinter;

$printer = new SqlPrinter(options: new ParserOptions('8.0.40', noBackslashEscapes: true));

echo $printer->printString('C:\temp'); // 'C:\temp'
```

The printer throws a `LogicException` in these cases:

- Parsers with different options created the parts of the statement.
- The printer has options, and a parser with other options created the statement or one of its parts.
- No parser created a part of the statement, and the printer has no options.

A suffix of the server version is not a difference: `8.0.40` and `8.0.40-log` are equal.

The printer cannot translate a statement from one `sql_mode` to another, because it copies expressions from the source text.
