<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShipMonk\MySqlParser\Ast\Ddl\Alter\AddColumn;
use ShipMonk\MySqlParser\Ast\Ddl\AlterTableStatement;
use ShipMonk\MySqlParser\Ast\Ddl\TableOption;
use ShipMonk\MySqlParser\Ast\Expression\CaseBranch;
use ShipMonk\MySqlParser\Ast\Expression\Expression;
use ShipMonk\MySqlParser\Ast\Expression\Identifier;
use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Expression\Parenthesized;
use ShipMonk\MySqlParser\Ast\Expression\Placeholder;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParser\Ast\TableName;
use ShipMonk\MySqlParser\MySqlParser;
use ShipMonk\MySqlParserTests\TestParser;
use function array_map;
use function str_repeat;

final class NodeFindTest extends TestCase
{

    public function testFindsNodesInSourceOrder(): void
    {
        $statement = TestParser::create()->parseSingleStatement(
            'SELECT a, :p1 FROM t WHERE b IN (SELECT c FROM u WHERE d = :p2) AND e = :p3 ORDER BY :p4 LIMIT :p5, :p6',
        );

        self::assertSame(['a', 'b', 'c', 'd', 'e'], self::getTexts($statement->find(Identifier::class)));
        self::assertSame([':p1', ':p2', ':p3', ':p4', ':p5', ':p6'], self::getTexts($statement->find(Placeholder::class)));
        self::assertSame(['t', 'u'], self::getTexts($statement->find(TableName::class)));
    }

    public function testFindIncludesTheNodeItself(): void
    {
        $statement = TestParser::create()->parseSingleStatement('SELECT CASE WHEN a THEN (b) END');
        $branch = $statement->find(CaseBranch::class)[0];

        self::assertSame('WHEN a THEN (b)', $branch->getSql());
        self::assertSame([$branch->when], $branch->when->find(Identifier::class));
        self::assertSame($statement, $statement->find(Node::class)[0]);
    }

    public function testFindByAbstractClassPutsNodeBeforeNodesBelowIt(): void
    {
        $statement = TestParser::create()->parseSingleStatement('SELECT a + f(b)');

        self::assertSame(['a + f(b)', 'a', 'f(b)', 'b'], self::getTexts($statement->find(Expression::class)));
    }

    #[DataProvider('provideClassesThatAreNotNodes')]
    public function testFindRejectsClassThatIsNotNode(string $class): void
    {
        $statement = TestParser::create()->parseSingleStatement('SELECT a FROM t');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Cannot find {$class}: it is not a node class.");

        $statement->find($class);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideClassesThatAreNotNodes(): iterable
    {
        yield 'class that is not a node' => [MySqlParser::class];
        yield 'class that does not exist' => ['ShipMonk\\MySqlParser\\Ast\\Query\\TableName'];
    }

    public function testFindInDeeplyNestedSql(): void
    {
        $depth = 2_000;
        $statement = TestParser::create()->parseSingleStatement('SELECT ' . str_repeat('(', $depth) . '1' . str_repeat(')', $depth));

        self::assertCount($depth, $statement->find(Parenthesized::class));
        self::assertCount(1, $statement->find(Literal::class));
    }

    public function testChildrenFromMoreSourcesKeepOrderOfProperties(): void
    {
        $parser = TestParser::create();
        $first = $parser->parseSingleStatement('ALTER TABLE t COMMENT = "x", ADD COLUMN a INT');
        $second = $parser->parseSingleStatement('ALTER TABLE t ENGINE = InnoDB');
        self::assertInstanceOf(AlterTableStatement::class, $first);
        self::assertInstanceOf(AlterTableStatement::class, $second);

        self::assertSame([$first->table, $first->options[0], $first->actions[0]], $first->getChildren());

        $merged = new AlterTableStatement($first->table, $first->actions, [...$first->options, ...$second->options], null, null, null, null);
        self::assertSame([$first->table, $first->actions[0], $first->options[0], $second->options[0]], $merged->getChildren());
        self::assertSame(['COMMENT', 'ENGINE'], array_map(static fn (TableOption $option): string => $option->name, $merged->find(TableOption::class)));
        self::assertCount(1, $merged->find(AddColumn::class));
    }

    /**
     * @param list<Node> $nodes
     * @return list<string>
     */
    private static function getTexts(array $nodes): array
    {
        return array_map(static fn (Node $node): string => $node->getSql(), $nodes);
    }

}
