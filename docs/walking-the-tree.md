# Walking the tree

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
- `FunctionCall::class` finds every call of a function, see [Function calls](#function-calls).
- `find()` sees only what the AST holds. In a `GenericStatement`, it searches `$parts`: the expressions, queries, names, data types and statements that the parser read. A statement with `$isChecked === false` has no parts, see [What the parser knows](../README.md#what-the-parser-knows).
- The content and the order of `GenericStatement::$parts` can change in a new version. Find a part by its class, not by its position.
- `Identifier` is a column name in most places, but also a variable of a stored program, `NEW.column` in a trigger, or a word value like `OFF` in `SET`.

In `SET`, each assignment is a `VariableAssignment` with its target and its value. A scope keyword stays in effect for the names after it, as on the server: in `SET GLOBAL a = 1, b = 2`, both targets are a `SystemVariable` with the scope `GLOBAL`. `SystemVariable::$name` is in lower case, without the scope.

Account statements, for example `CREATE USER`, `ALTER USER` and `SET PASSWORD`, keep passwords as written. `Password::$value` holds the decoded text of the string, and `getSql()` of the statement contains the password too. The hash of `IDENTIFIED WITH plugin AS '...'` and the challenge response of `FINISH REGISTRATION` are `AuthenticationString` nodes. Remove these secrets before you write a statement to a log: replace the source range of each `Password` and `AuthenticationString` node, which `find()` gives. A syntax error quotes only the source text, so it does not show more than the statement itself.

`find(TableName::class)` returns every table name and view name of the statement, for example in `FROM`, `JOIN`, `INSERT`, `DELETE`, `REFERENCES` and table definitions. It also returns references to a common table expression, because they look the same. Where the grammar accepts a table or an alias, the result also contains the alias: the targets of a multi-table `DELETE` and the names after `FOR UPDATE OF`. The names of procedures, functions, events and triggers are `QualifiedName` nodes.

For a walk with your own rules, use `getChildren()`. It returns the nodes directly below a node as `list<Node>`. This example finds the aggregates of a query. It does not go into subqueries, and it skips an aggregate with `OVER`, because that is a window function:

```php
use ShipMonk\MySqlParser\Ast\Expression\AggregateFunctionCall;
use ShipMonk\MySqlParser\Ast\Expression\Subquery;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\MySqlParser;

function printAggregates(Node $node): void
{
    if ($node instanceof Subquery) {
        return;
    }
    if ($node instanceof AggregateFunctionCall && $node->over === null) {
        echo $node->name, "\n"; // MAX, GROUP_CONCAT
    }
    foreach ($node->getChildren() as $child) {
        printAggregates($child);
    }
}

$sql = 'SELECT MAX(price), GROUP_CONCAT(title), SUM(price) OVER (), (SELECT COUNT(*) FROM author) FROM book';
printAggregates((new MySqlParser())->parseSingleStatement($sql));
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

A space before `(` or a schema gives a `PlainFunctionCall`, also for `COUNT (a)` and `s.count(a)`: with the default `sql_mode`, the server then calls a stored function. A check like `$call->name === 'NOW'` thus also needs `$call->schema === null`.

`MATCH ... AGAINST` is a `MatchAgainst`, not a call. `a AT TIME ZONE ...` in `CAST` and an aliased argument of a loadable function are not calls either.

Forms with the same meaning have the same AST. These words are left out: `ALL` in an aggregate, `INTEGER` after `SIGNED` and `UNSIGNED`, `INTERVAL` after `AT TIME ZONE`, `FROM` and `FOR` in `SUBSTRING`, `IN` in `POSITION`. `GET_FORMAT(TIMESTAMP, ...)` is the same as `GET_FORMAT(DATETIME, ...)`. `getSql()` has the exact text.

`DataType` is the type of a column and also the target type of `CAST` and `JSON_VALUE`. Thus `find(DataType::class)` in a table definition also returns the types of casts in its expressions. Read `ColumnDefinition::$type` for the types of the columns only.
