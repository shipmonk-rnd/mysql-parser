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
- `find()` sees only what the AST holds. It returns nothing from a `GenericStatement` and from the parts listed in [What the parser knows](../README.md#what-the-parser-knows).

`find(TableName::class)` returns the tables of `FROM`, `JOIN` and `UPDATE`. It also returns references to a common table expression, because they look the same. The target table of `INSERT`, `DELETE` and table definitions is not in the result, because it is a `QualifiedName`.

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

Every call extends `FunctionCall` and has an upper-case `$name`. The name of the function decides the class:

| Function | Class |
|---|---|
| `COUNT`, `SUM`, `MAX`, `JSON_ARRAYAGG` and the other aggregates | `AggregateFunctionCall` |
| `GROUP_CONCAT` | `GroupConcatExpression`, a subclass of `AggregateFunctionCall` |
| `ROW_NUMBER`, `LAG`, `NTH_VALUE` and the other functions that need `OVER` | `WindowFunctionCall` |
| `CAST`, `CONVERT(a, type)` | `CastExpression` |
| `CONVERT(a USING charset)` | `ConvertUsingExpression` |
| `CHAR`, `EXTRACT`, `GET_FORMAT`, `JSON_VALUE`, `TIMESTAMPADD`, `TIMESTAMPDIFF`, `TRIM`, `WEIGHT_STRING` | `CharExpression`, `ExtractExpression`, ... |
| all others, also stored and loadable functions | `PlainFunctionCall` |

`PlainFunctionCall::$writtenName` is the name as written, for example `My_Func`.

Forms with the same meaning have the same AST. These words are left out: `ALL` in an aggregate, `INTEGER` after `SIGNED` and `UNSIGNED`, `INTERVAL` after `AT TIME ZONE`. `GET_FORMAT(TIMESTAMP, ...)` is the same as `GET_FORMAT(DATETIME, ...)`. `getSql()` has the exact text.

`DataType` is the type of a column and also the target type of `CAST` and `JSON_VALUE`. Thus `find(DataType::class)` in a table definition also returns the types of casts in its expressions. Read `ColumnDefinition::$type` for the types of the columns only.
