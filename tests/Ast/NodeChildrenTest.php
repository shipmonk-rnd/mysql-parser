<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParserTests\Ast;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionProperty;
use ShipMonk\MySqlParser\Ast\Node;
use ShipMonk\MySqlParserTests\StatementFile;
use ShipMonk\MySqlParserTests\TestParser;
use SplFileInfo;
use function array_diff;
use function array_intersect;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function dirname;
use function is_array;
use function is_subclass_of;
use function sort;
use function spl_object_id;
use function str_replace;
use function strlen;
use function substr;

/**
 * Checks each node class: getChildren() against the public properties, and the parameters of the constructor.
 * A node class without a statement in accepted.sql fails the test.
 */
final class NodeChildrenTest extends TestCase
{

    public function testChildrenAreAllNodesOfPublicProperties(): void
    {
        $testedClasses = [];

        foreach (self::getNodes() as $node) {
            $testedClasses[$node::class] = true;

            self::assertNotNull($node->getParserOptions(), $node::class . ' must know the options of its parser.');

            $expected = [];
            foreach (self::getNodesOfProperties($node) as $child) {
                $expected[] = spl_object_id($child);
            }

            $actual = [];
            foreach ($node->getChildren() as $child) {
                $actual[] = spl_object_id($child);
            }

            sort($expected);
            sort($actual);
            self::assertSame($expected, $actual, 'Children of ' . $node::class . ': ' . $node->getSql());
        }

        self::assertSame([], array_values(array_diff(self::getNodeClasses(includeAbstract: false), array_keys($testedClasses))), 'accepted.sql must contain each node class.');
    }

    public function testChildrenAreInSourceOrderWithoutOverlapAndInsideParent(): void
    {
        foreach (self::getNodes() as $node) {
            $previousEnd = $node->getStartOffset();

            foreach ($node->getChildren() as $child) {
                $message = $child::class . ' in ' . $node::class . ': ' . $node->getSql();
                self::assertGreaterThanOrEqual($previousEnd, $child->getStartOffset(), $message);
                self::assertLessThanOrEqual($node->getEndOffset(), $child->getEndOffset(), $message);
                $previousEnd = $child->getEndOffset();
            }
        }
    }

    public function testConstructorsHaveNoDefaultValues(): void
    {
        $optionalParameters = [];

        foreach (self::getNodeClasses(includeAbstract: true) as $class) {
            foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
                if ($parameter->isOptional()) {
                    $optionalParameters[] = "{$class}::\${$parameter->getName()}";
                }
            }
        }

        self::assertSame([], $optionalParameters);
    }

    /**
     * PHP permits such a property, but then an array cast and a dump show two properties with one name.
     */
    public function testNoNodeClassHasPropertyWithNameOfPrivatePropertyOfNode(): void
    {
        $getName = static fn (ReflectionProperty $property): string => $property->getName();
        $privateNames = array_map($getName, (new ReflectionClass(Node::class))->getProperties(ReflectionProperty::IS_PRIVATE));
        self::assertNotSame([], $privateNames);

        foreach (self::getNodeClasses(includeAbstract: false) as $class) {
            $names = array_map($getName, (new ReflectionClass($class))->getProperties());
            self::assertSame([], array_values(array_intersect($names, $privateNames)), $class);
        }
    }

    /**
     * @return list<Node>
     */
    private static function getNodes(): array
    {
        $nodes = [];

        foreach (StatementFile::provideAccepted() as [$sql, $sqlMode]) {
            foreach (TestParser::create($sqlMode)->parse($sql) as $statement) {
                $nodes[] = $statement;
            }
        }

        // the loop does not use getChildren(), because the test checks it
        for ($i = 0; $i < count($nodes); $i++) {
            foreach (self::getNodesOfProperties($nodes[$i]) as $child) {
                $nodes[] = $child;
            }
        }

        return $nodes;
    }

    /**
     * @return iterable<Node>
     */
    private static function getNodesOfProperties(Node $node): iterable
    {
        foreach ((new ReflectionClass($node))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            yield from self::getNodesOfValue($property->getValue($node));
        }
    }

    /**
     * @return iterable<Node>
     */
    private static function getNodesOfValue(mixed $value): iterable
    {
        if ($value instanceof Node) {
            yield $value;
        } elseif (is_array($value)) {
            foreach ($value as $item) {
                yield from self::getNodesOfValue($item);
            }
        }
    }

    /**
     * @return list<class-string<Node>>
     */
    private static function getNodeClasses(bool $includeAbstract): array
    {
        $directory = dirname(__DIR__, 2) . '/src/Ast';
        $classes = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            $class = 'ShipMonk\MySqlParser\Ast' . str_replace('/', '\\', substr($file->getPathname(), strlen($directory), -strlen('.php')));
            if (is_subclass_of($class, Node::class) && ($includeAbstract || !(new ReflectionClass($class))->isAbstract())) {
                $classes[] = $class;
            }
        }

        self::assertNotSame([], $classes);

        return $classes;
    }

}
