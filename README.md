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

$parser = new MySqlParser();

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
- `$statement->kind`, `isDdl()` and `returnsRowset()` work for every statement.
- `getSql()`, `getStartOffset()` and `getEndOffset()` of a node give its source text and position. The text includes comments.

Both methods throw `SqlSyntaxException`:

```php
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\SqlSyntaxException;

try {
    (new MySqlParser())->parse("SELECT id\nFROM book WHERE");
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
| Views, triggers, stored programs, events, databases, `CALL`, `SET`, `EXPLAIN`, transactions, locks, prepared statements | yes | `GenericStatement` with its kind |
| `SHOW`, user management, replication, server administration, table maintenance | leading keywords only | `GenericStatement` with `$isChecked === false` |

The AST does not hold every detail yet. Use `getSql()` of the nearest node to read these parts:

- keywords inside a function call: `DISTINCT`, the type in `CAST`, the unit in `EXTRACT`, `ORDER BY` and `SEPARATOR` in `GROUP_CONCAT`
- the character set introducer of a string, and the keyword of a `DATE`, `TIME` or `TIMESTAMP` literal
- the search mode of `MATCH ... AGAINST`
- index hints, optimizer hints, window frames and the columns of `JSON_TABLE`
- the variables and the file of `INTO`
- the alias in `DELETE FROM t AS a` and the row alias of `INSERT`
- partition definitions

Other facts:

- The parser reads SQL with the default `sql_mode` of MySQL 8.0. For example, `ANSI_QUOTES` is off.
- The placeholders `?` and `:name` are valid where the server accepts a parameter marker.
- `DELIMITER` is a command of the `mysql` client. It is not SQL, thus the parser rejects it.
- The parser checks the syntax only. It does not know if a table or a column exists.

## Walking the tree

`find()` returns all nodes of one class in a node and below it. The result is typed: PHPStan sees `list<Placeholder>` here.

```php
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\MySqlParser;

$statement = (new MySqlParser())->parseSingleStatement('SELECT * FROM book WHERE author_id = :author LIMIT :offset, :limit');

foreach ($statement->find(Placeholder::class) as $placeholder) {
    echo $placeholder->name, "\n"; // author, offset, limit
}
```

- The nodes are in the order of the source text. A node comes before the nodes below it.
- The node itself is a part of the search: `$where->find(Identifier::class)` also works when the whole `$where` is one identifier.
- An abstract class finds all its subclasses, for example `Expression::class`.
- `find()` sees only what the AST holds. It returns nothing from a `GenericStatement` and from the parts listed in [What the parser knows](#what-the-parser-knows).

`find(TableName::class)` returns the tables of `FROM`, `JOIN` and `UPDATE`. It also returns references to a common table expression, because they look the same. The target table of `INSERT`, `DELETE` and table definitions is not in the result, because it is a `QualifiedName`.

For a walk with your own rules, use `getChildren()`. It returns the nodes directly below a node as `list<Node>`. This example does not go into subqueries:

```php
use ShipMonk\MySqlParser\Ast\Expression\FunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\MySqlParser;

function printFunctions(Node $node): void
{
    if ($node instanceof Subquery) {
        return;
    }
    if ($node instanceof FunctionCall) {
        echo $node->name, "\n";
    }
    foreach ($node->getChildren() as $child) {
        printFunctions($child);
    }
}

printFunctions((new MySqlParser())->parseSingleStatement('SELECT MAX(price), (SELECT COUNT(*) FROM author) FROM book')); // MAX
```

## Printer

```php
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\Printer\SqlPrinter;

$statement = (new MySqlParser())->parseSingleStatement('create table `book` (id int unsigned auto_increment primary key, `order` int, key (`order`)) engine=InnoDB');

echo (new SqlPrinter(indent: '    '))->print($statement);
```

```sql
CREATE TABLE book (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order` INT,
    INDEX (`order`)
) ENGINE InnoDB
```

- Table and index statements are written from their structure.
- `SELECT` and `INSERT ... SELECT` keep their text, and each clause starts on a new line.
- All other statements keep their text on one line.
- A statement with a comment keeps its text, thus no comment is lost.

You can build a new table or index statement from parsed parts and print it:

- Expressions must come from the parser, because the printer writes their source text. Literals can be new, except `DATE`, `TIME` and `TIMESTAMP` literals.
- Partition definitions, the query of `CREATE TABLE ... SELECT` and `OtherAction` must also come from the parser.
- Comments between the parts are not printed.

The printer throws `LogicException` when it cannot write a node. All other statements, for example `SELECT` and `DELETE`, must come from the parser.

## Verification

The server is the reference. The tests send each statement to MySQL with a server-side `PREPARE`, which checks the syntax and does not run the statement.

In the repository:

- [accepted.sql](tests/Data/accepted.sql) and [rejected.sql](tests/Data/rejected.sql): the server and the parser must agree on each statement.
- Mutants: the test deletes, duplicates, swaps or replaces one token of each accepted statement. The parser must accept each mutant that the server accepts.

Outside of the repository, we compare the parser with the server on the statements of the MySQL 8.0.40 test suite:

| | Statements |
|---|---|
| Compared | 174,405 |
| The server accepts, the parser rejects | 0 |
| The server rejects, the parser accepts | 327 (0.19 %) |

Most of the 327 statements are of a kind that the parser recognizes by its leading keywords only.

Known difference: the server accepts a space after the `@` of a user variable (`SELECT @ a`), the parser does not.

## Backward compatibility

The public API is the classes with the `@api` tag: `MySqlParser`, `SqlSyntaxException`, `SqlPrinter` and the classes in `Ast`. All other classes can change in any version.

Before version 1.0, a minor version can change the AST. The parts of the list above get their own nodes and properties.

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

`MYSQL_DSN`, `MYSQL_USER` and `MYSQL_PASSWORD` select another server.

## License

MIT
