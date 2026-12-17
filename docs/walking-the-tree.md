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
- `FunctionCall` is a function with a plain argument list. `AggregateFunctionCall`, `WindowFunctionCall` and functions with keywords in the call, for example `CastExpression`, are other classes.
- `find()` sees only what the AST holds. It returns nothing from a `GenericStatement` and from the parts listed in [What the parser knows](../README.md#what-the-parser-knows).

`find(TableName::class)` returns the tables of `FROM`, `JOIN` and `UPDATE`. It also returns references to a common table expression, because they look the same. The target table of `INSERT`, `DELETE` and table definitions is not in the result, because it is a `QualifiedName`.

For a walk with your own rules, use `getChildren()`. It returns the nodes directly below a node as `list<Node>`. This example does not go into subqueries:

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
    if ($node instanceof AggregateFunctionCall) {
        echo $node->name, "\n";
    }
    foreach ($node->getChildren() as $child) {
        printAggregates($child);
    }
}

printAggregates((new MySqlParser())->parseSingleStatement('SELECT MAX(price), (SELECT COUNT(*) FROM author) FROM book')); // MAX
```
