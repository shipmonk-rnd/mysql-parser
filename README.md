# MySQL parser for PHP

Strictly typed parser of **MySQL 8.0** SQL. It turns a text with SQL statements into immutable, typed objects.

- 🐬 **Agrees with the server:** MySQL 8.0.40 is the reference. On 174,405 statements of the MySQL test suite, the parser accepts every statement that the server accepts, see [Verification](#verification)
- 🧷 **Typed:** one class for each node, enums for keywords, no arrays of tokens
- 📍 **Exact positions:** each node knows its source text, and each syntax error has its line and column
- 🖨️ **DDL printer:** writes `CREATE TABLE`, `ALTER TABLE` and index statements in one canonical form
- 🕸️ **Zero dependencies:** only PHP 8.1+
- 🔬 **PHPStan max level, 100 % coverage**

## Installation

```sh
composer require shipmonk/mysql-parser
```

## Quick start

```php
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;

$parser = new MySqlParser(new ParserOptions('8.0.40'));

foreach ($parser->parse('ALTER TABLE book ADD COLUMN price DECIMAL(10, 2) NOT NULL, ALGORITHM = INSTANT; SELECT 1') as $statement) {
    if ($statement instanceof AlterTableStatement) {
        echo $statement->table->name, "\n"; // book
        echo $statement->algorithm?->value, "\n"; // INSTANT

        foreach ($statement->actions as $action) {
            if ($action instanceof AddColumn) {
                echo $action->column->name, ' ', $action->column->type->name, "\n"; // price DECIMAL
            }
        }
    }
}
```

- `parse()` returns a list of statements. Empty statements are left out.
- `parseSingleStatement()` returns one statement. It throws when the text does not have exactly one.
- `$statement->kind`, `isDdl()` and `returnsRowset()` work for every statement. The kind names the verb of the statement and the type of its object, for example `StatementKind::Commit`, `StatementKind::CreateUser` or `StatementKind::SetNames`.
- `getSql()`, `getStartOffset()` and `getEndOffset()` of a node give its source text and position. The text includes comments.
  - The text of a top-level statement goes from semicolon to semicolon. It includes a semicolon inside a version comment, as in `/*!80000 SELECT 1; */`.
  - The text of any other node goes from its first to its last token. Thus a version comment can start or end outside of it. The printer adds the missing part.
  - A node keeps the whole source text of its `parse()` call in memory. If you keep only the text of a node, store the result of `getSql()`.
- `$statement->find(Placeholder::class)` returns all nodes of a class, see [Walking the tree](docs/walking-the-tree.md).

Both methods throw `SqlSyntaxException`:

```php
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\SqlSyntaxException;

try {
    (new MySqlParser(new ParserOptions('8.0.40')))->parse("SELECT id\nFROM book WHERE");
} catch (SqlSyntaxException $e) {
    echo $e->getMessage(); // Syntax error end of input at line 2, column 16: expected expression.
    echo $e->sqlLine, $e->sqlColumn, $e->offset;
}
```

## What the parser knows

| Statements | Grammar check | Result |
|---|---|---|
| `SELECT`, `INSERT`, `REPLACE`, `UPDATE`, `DELETE`, expressions | yes | AST |
| `CREATE` / `ALTER` / `DROP` / `RENAME` / `TRUNCATE TABLE`, `CREATE` / `DROP INDEX` | yes | AST |
| `CREATE` / `ALTER VIEW`, `CALL`, `EXPLAIN` of a statement or a connection | yes | AST |
| `SHOW`, `ANALYZE` / `CHECK` / `CHECKSUM` / `OPTIMIZE` / `REPAIR TABLE` | yes | AST |
| `GRANT`, `REVOKE`, `CREATE` / `ALTER` / `DROP` / `RENAME USER`, `CREATE` / `DROP ROLE`, `SET PASSWORD`, `SET ROLE`, `SET DEFAULT ROLE` | yes | AST |
| `DROP VIEW`, `DESCRIBE` of a table, triggers, stored programs, events, databases, `SET`, `DO`, `START TRANSACTION`, `BEGIN`, `COMMIT`, `ROLLBACK`, savepoints, locks, prepared statements | yes | `GenericStatement` with its kind and its parsed parts |
| Replication, server administration, tablespaces, `LOAD`, `HANDLER`, `XA`, `HELP` and some other statements | leading keywords only | `GenericStatement` with `$isChecked === false` |

Other facts:

- The parser reads SQL as the server version and the `sql_mode` in its [options](#options).
- The placeholders `?` and `:name` are valid where the server accepts a parameter marker.
- `DELIMITER` is a command of the `mysql` client. It is not SQL, thus the parser rejects it.
- The parser checks the syntax only. It does not know if a table or a column exists.

## Options

The parser needs the version of your server. If your connection has a `sql_mode` other than the default, also give its flags:

```php
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;

$parser = new MySqlParser(new ParserOptions('8.0.40', ansiQuotes: true)); // "name" is an identifier

[$serverVersion, $sqlMode] = $pdo->query('SELECT VERSION(), @@sql_mode')->fetch(PDO::FETCH_NUM);
$parser = new MySqlParser(ParserOptions::fromSqlMode($serverVersion, $sqlMode));
```

| Option | Default | `sql_mode` |
|---|---|---|
| `serverVersion` | required | |
| `ansiQuotes` | `false` | `ANSI_QUOTES` |
| `pipesAsConcat` | `false` | `PIPES_AS_CONCAT` |
| `noBackslashEscapes` | `false` | `NO_BACKSLASH_ESCAPES` |
| `highNotPrecedence` | `false` | `HIGH_NOT_PRECEDENCE` |
| `ignoreSpace` | `false` | `IGNORE_SPACE` |

The parser supports MySQL 8.0.34 and newer 8.0 versions. For another server, give the nearest supported version: the parser then reads the SQL as that version does.

Other modes do not change the parsing. A `SET sql_mode = ...` inside the parsed text does not change the options. See [Parser options](docs/parser-options.md) for the details.

## Printer

```php
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;
use ShipMonk\MySqlParser\Printer\SqlPrinter;

$statement = (new MySqlParser(new ParserOptions('8.0.40')))->parseSingleStatement('create table `book` (id int unsigned auto_increment primary key, `order` int, key (`order`)) engine=InnoDB');

echo (new SqlPrinter(indent: '    '))->print($statement);
```

```sql
CREATE TABLE book (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order` INT,
    INDEX (`order`)
) ENGINE InnoDB
```

- Table and index statements are written from their structure. `KEY` is printed as `INDEX`, and `CONSTRAINT` without a name is left out.
- `SELECT` and `INSERT ... SELECT` keep their text, and each clause starts on a new line.
- All other statements keep their text on one line.
- A statement with a comment keeps its text unchanged, also its whitespace. Thus no comment is lost, and no comment gets a new meaning.

You can build a new table or index statement from parsed parts and print it:

- Expressions must come from the parser, because the printer writes their source text. Literals can be new, for example `new Literal(LiteralType::Integer, '5', null)`. The last argument is the character set of an introducer, such as `latin1` for `_latin1'a'`.
- Partition definitions, the query of `CREATE TABLE ... SELECT` and the `ALTER TABLE` actions `KeywordAction`, `OrderBy` and those of partitions must also come from the parser.
- Comments between the parts are not printed.

The printer takes the options from the parsed nodes. It throws `LogicException` when parsers with different options created them. A statement without a parsed part, `printName()` and `printString()` need the options in the printer: `new SqlPrinter(options: $options)`.

The printer throws `LogicException` when it cannot write a node. All other statements, for example `SELECT` and `DELETE`, must come from the parser.

## Verification

The server is the reference. The tests send each statement to MySQL with a server-side `PREPARE`, which checks the syntax and does not run the statement.

In the repository:

- [accepted.sql](tests/Data/accepted.sql) and [rejected.sql](tests/Data/rejected.sql): the server and the parser must agree on each statement. The CI does this with the oldest supported version and with the newest 8.0 version. The subdirectories of [tests/Data](tests/Data) have the statements for other values of `sql_mode`.
- Mutants: the test deletes, duplicates, swaps or replaces one token of each accepted statement. The parser must accept each mutant that the server accepts.

Outside of the repository, we compare the parser with the server on the statements of the MySQL 8.0.40 test suite:

| | Statements |
|---|---|
| Compared | 174,405 |
| The server accepts, the parser rejects | 0 |
| The server rejects, the parser accepts | 206 (0.12 %) |

145 of the 206 statements are of a kind that the parser recognizes by its leading keywords only.

## Backward compatibility

The public API is the classes with the `@api` tag: `MySqlParser`, `ParserOptions`, `SqlSyntaxException`, `SqlPrinter` and the classes in `Ast`. All other classes can change in any version.

Before version 1.0, a minor version can change the AST.

The content and the order of `GenericStatement::$parts` are not a part of the API: a new version can add parts or give a statement a class of its own. Read the parts with `find()`, or with `getChildren()` and `instanceof`, not by their position.

## Development

```sh
composer check          # all checks without a server
composer check:cs       # coding standard
composer check:types    # PHPStan, level max
composer check:tests    # PHPUnit
composer check:coverage # PHPUnit with coverage and coverage guard

docker compose up --detach --wait
composer check:server   # compares the parser with the MySQL server
```

`MYSQL_DSN`, `MYSQL_USER` and `MYSQL_PASSWORD` select another server. `MYSQL_VERSION` selects the image of `docker compose`, for example `MYSQL_VERSION=8.0.34`.

## License

MIT
