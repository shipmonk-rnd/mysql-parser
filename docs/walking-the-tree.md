# Walking the tree

`find()` returns all nodes of one class in a node and below it. The result is typed: PHPStan sees `list<Placeholder>` here.

```php
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;

$statement = (new MySqlParser(new ParserOptions('8.0.40')))->parseSingleStatement('SELECT * FROM book WHERE author_id = :author LIMIT :offset, :limit');

foreach ($statement->find(Placeholder::class) as $placeholder) {
    echo $placeholder->name, "\n"; // author, offset, limit
}
```

- The nodes are in the order of the source text. A node comes before the nodes below it.
- The node itself is a part of the search: `$where->find(Identifier::class)` also works when the whole `$where` is one identifier.
- An abstract class finds all its subclasses, for example `Expression::class`.
- A class that is not a node class causes a `LogicException`, also a class that does not exist.
- `FunctionCall::class` finds every call of a function, see [Function calls](#function-calls).
- `find()` sees only what the AST holds. In a `GenericStatement`, it searches `$parts`: the expressions, queries, names, data types and statements that the parser read. A statement with `$isChecked === false` has no parts, see [What the parser knows](../README.md#what-the-parser-knows).
- The content and the order of `GenericStatement::$parts` can change in a new version. Find a part by its class, not by its position.
- `Identifier` is a column name in most places, but also a variable of a stored program, `NEW.column` in a trigger, or a word value like `OFF` in `SET`.

In `SET`, each assignment is a `VariableAssignment` with its target and its value. A scope keyword stays in effect for the names after it, as on the server: in `SET GLOBAL a = 1, b = 2`, both targets are a `SystemVariable` with the scope `GLOBAL`. `SystemVariable::$name` is in lower case, without the scope.

Account statements, for example `CREATE USER`, `ALTER USER` and `SET PASSWORD`, keep passwords as written. `Password::$value` holds the decoded text of the string, and `getSql()` of the statement contains the password too. The hash of `IDENTIFIED WITH plugin AS '...'` and the challenge response of `FINISH REGISTRATION` are `AuthenticationString` nodes. Remove these secrets before you write a statement to a log: replace the source range of each `Password` and `AuthenticationString` node, which `find()` gives. A syntax error quotes only the source text, so it does not show more than the statement itself.

`find(TableName::class)` returns every table name and view name that the AST holds. Examples are the names in `FROM`, `JOIN`, `INSERT`, `DELETE`, `REFERENCES` and table definitions. Some table names are not in the result:

- A statement that the parser recognizes by its leading keywords only has no parts. Examples are `LOAD DATA` and `LOAD XML ... INTO TABLE t`, `HANDLER t` and `FLUSH TABLES t`.
- The table part of a column reference (`t.a`, `t.*`) is not a `TableName`.

Some names in the result are not table names:

- A reference to a common table expression is a `TableName`, because the parser cannot see a difference.
- Some places accept a table or an alias. There, the result also contains the alias. These places are the targets of a multi-table `DELETE`, `FOR UPDATE OF` and `FOR SHARE OF`.

In `SHOW COLUMNS FROM t FROM s` and `SHOW INDEX FROM t FROM s`, the `TableName` is `t` without a schema. The statement keeps `s` in `$database`, and the server uses it in place of the schema.

The names of procedures, functions, triggers and events are `StoredProgramName` nodes. MySQL calls these objects stored programs. The AST keeps a `StoredProgramName` in these statements:

- `CALL`
- `CREATE`, `ALTER` and `DROP` of a procedure, a function, a trigger or an event
- `SHOW CREATE` and `SHOW ... CODE`
- `GRANT` and `REVOKE` with `ON PROCEDURE` or `ON FUNCTION`

A function call in an expression, for example `SELECT s.f(1)`, is a `PlainFunctionCall`. It keeps the schema and the name as the strings `$schema` and `$name`.

`TableName` and `StoredProgramName` extend `ObjectName`. `find(ObjectName::class)` returns the nodes of both classes.

`find(Subquery::class)` returns the queries in parentheses that are expressions: a scalar or row subquery and the subquery of `EXISTS`, `IN`, `ANY`, `SOME` and `ALL`. The query of a common table expression or of a derived table is not an expression. `CommonTableExpression::$query` and `DerivedTable::$query` hold its `QueryExpression`, and `find(QueryExpression::class)` returns the queries of all these places. The outer parentheses are not a part of the `QueryExpression`. More parentheses inside them are a `ParenthesizedQuery`, for example in `FROM ((SELECT 1)) AS d`.

`InsertStatement` is the class of `INSERT` and `REPLACE`, and `$kind` tells them apart. Its `$source` is one of three classes. This example reads the columns and the values of each row:

```php
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Statement\ColumnAssignment;
use ShipMonk\MySqlParser\Ast\Statement\InsertAssignments;
use ShipMonk\MySqlParser\Ast\Statement\InsertQuery;
use ShipMonk\MySqlParser\Ast\Statement\InsertStatement;
use ShipMonk\MySqlParser\Ast\Statement\InsertValues;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;

$insert = (new MySqlParser(new ParserOptions('8.0.40')))->parseSingleStatement('INSERT INTO t (a, b) VALUES (1, 2), (3, 4)');
if (!$insert instanceof InsertStatement) {
    throw new LogicException('Not an INSERT or REPLACE.');
}

$source = $insert->source;
$columns = $source->getTargetColumns(); // a, b
$rows = match (true) {
    $source instanceof InsertValues => $source->rows,
    $source instanceof InsertAssignments => [array_map(static fn (ColumnAssignment $assignment): Expression => $assignment->value, $source->assignments)],
    $source instanceof InsertQuery => null, // the server gets the rows from $source->query
};
```

- `getTargetColumns()` is empty when the statement names no column, as in `INSERT INTO t VALUES (1, 2)`. A row then has a value for each visible column of the table, or no value at all.
- `INSERT INTO t VALUES ROW(1, 2)` is an `InsertQuery`, because `VALUES ROW(...)` is a query that can have `ORDER BY` and `LIMIT`. The body of the query is a `TableValueConstructor` with the rows.

`DeleteStatement` has two subclasses. `getTables()` gives the table references in `FROM` or `USING` for both. A join is one element, and `find(NamedTable::class)` on it gives the single tables.

- `SingleTableDeleteStatement` is `DELETE FROM t`. Its `$table` is a `NamedTable` with the alias and the partitions.
- `MultiTableDeleteStatement` is `DELETE x FROM t AS x JOIN u` and `DELETE FROM x USING t AS x JOIN u`. Its `$targets` are the tables that lose rows. Each one is the name or the alias of a table in `$tables`.

For a walk with your own rules, use `getChildren()`. It returns the nodes directly below a node as `list<Node>`. This example finds the aggregates of a query. It does not go into subqueries, common table expressions and derived tables, and it skips an aggregate with `OVER`, because that is a window function:

```php
use ShipMonk\MySqlParser\Ast\Expression\AggregateFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\Query\CommonTableExpression;
use ShipMonk\MySqlParser\Ast\Query\DerivedTable;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParser\ParserOptions;

function printAggregates(Node $node): void
{
    if ($node instanceof Subquery || $node instanceof CommonTableExpression || $node instanceof DerivedTable) {
        return;
    }
    if ($node instanceof AggregateFunctionCall && $node->over === null) {
        echo $node->name, "\n"; // MAX, GROUP_CONCAT
    }
    foreach ($node->getChildren() as $child) {
        printAggregates($child);
    }
}

$sql = 'SELECT MAX(price), GROUP_CONCAT(title), SUM(price) OVER (), (SELECT COUNT(*) FROM author) FROM (SELECT price, MIN(title) AS title FROM book GROUP BY price) b';
printAggregates((new MySqlParser(new ParserOptions('8.0.40')))->parseSingleStatement($sql));
```

## Function calls

Every call extends `FunctionCall`. `$name` is the function name as written, in upper case: `Substr(a, 1)` has the name `SUBSTR`, not `SUBSTRING`. The name of the function decides the class:

| Function | Class |
|---|---|
| `COUNT`, `SUM`, `MAX`, `JSON_ARRAYAGG` and the other aggregates | `PlainAggregateFunctionCall` with `$function` |
| `GROUP_CONCAT` | `GroupConcatExpression` |
| `ROW_NUMBER`, `LAG`, `NTH_VALUE` and the other functions that need `OVER` | `WindowFunctionCall` with `$function` |
| `CAST`, `CONVERT(a, type)` | `CastExpression` |
| `CONVERT(a USING charset)` | `ConvertUsingExpression` |
| `CHAR`, `EXTRACT`, `GET_FORMAT`, `JSON_VALUE`, `TIMESTAMPADD`, `TIMESTAMPDIFF`, `TRIM`, `WEIGHT_STRING` | `CharExpression`, `ExtractExpression`, ... |
| all others, also stored and loadable functions | `PlainFunctionCall` |

Both aggregate classes extend `AggregateFunctionCall`. `PlainFunctionCall::$writtenName` keeps the case of the name, for example `My_Func`.

A space before `(` or a schema gives a `PlainFunctionCall`, also for `COUNT (a)` and `s.count(a)`: the server then calls a stored function. With the option [`ignoreSpace`](parser-options.md#ignorespace), only the schema has this effect: `COUNT (a)` is then the same call as `COUNT(a)`. A check like `$call->name === 'NOW'` thus also needs `$call->schema === null`.

`MATCH ... AGAINST` is a `MatchAgainst`, not a call. `a AT TIME ZONE ...` in `CAST` and an aliased argument of a loadable function are not calls either.

Forms with the same meaning have the same AST. These words are left out: `ALL` in an aggregate, `INTEGER` after `SIGNED` and `UNSIGNED`, `INTERVAL` after `AT TIME ZONE`, `FROM` and `FOR` in `SUBSTRING`, `IN` in `POSITION`. `GET_FORMAT(TIMESTAMP, ...)` is the same as `GET_FORMAT(DATETIME, ...)`. `getSql()` has the exact text.

`DataType` is the type of a column and also the target type of `CAST` and `JSON_VALUE`. Thus `find(DataType::class)` in a table definition also returns the types of casts in its expressions. Read `ColumnDefinition::$type` for the types of the columns only.
