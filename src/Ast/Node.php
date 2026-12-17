<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

use function array_pop;
use function array_reverse;
use function substr;
use function usort;

/**
 * @api
 */
abstract class Node
{

    private string $source = '';

    private int $startOffset = 0;

    private int $endOffset = 0;

    /**
     * Exact source text of the node, comments included.
     * It is empty for a node that the parser did not create.
     */
    public function getSql(): string
    {
        return substr($this->source, $this->startOffset, $this->endOffset - $this->startOffset);
    }

    public function getStartOffset(): int
    {
        return $this->startOffset;
    }

    public function getEndOffset(): int
    {
        return $this->endOffset;
    }

    /**
     * Nodes directly below this node, in the order of the source text.
     *
     * @return list<Node>
     */
    abstract public function getChildren(): array;

    /**
     * Finds all nodes of a class in this node and below it. The node itself is a part of the search.
     * A node comes before the nodes below it, and the nodes are in the order of the source text.
     *
     * @param class-string<T> $class node class; an abstract class finds all its subclasses
     * @return list<T>
     *
     * @template T of Node
     */
    final public function find(string $class): array
    {
        $found = [];
        $stack = [$this];

        // a stack instead of recursion: the depth of the tree depends on the parsed text
        while ($stack !== []) {
            $node = array_pop($stack);
            if ($node instanceof $class) {
                $found[] = $node;
            }
            foreach (array_reverse($node->getChildren()) as $child) {
                $stack[] = $child;
            }
        }

        return $found;
    }

    /**
     * @param T|list<T>|null ...$parts
     * @return list<T>
     *
     * @template T of Node
     */
    final protected static function collect(self|array|null ...$parts): array
    {
        $nodes = [];
        foreach ($parts as $part) {
            if ($part instanceof self) {
                $nodes[] = $part;
            } elseif ($part !== null) {
                foreach ($part as $node) {
                    $nodes[] = $node;
                }
            }
        }

        return $nodes;
    }

    /**
     * For a node whose parts can have more than one order in the source text.
     * The order of the parts stays when they are not from one source text.
     *
     * @param T|list<T>|null ...$parts
     * @return list<T>
     *
     * @template T of Node
     */
    final protected static function collectInSourceOrder(self|array|null ...$parts): array
    {
        $nodes = self::collect(...$parts);
        $source = null;
        foreach ($nodes as $node) {
            $source ??= $node->source;
            if ($node->source !== $source) {
                return $nodes;
            }
        }
        usort($nodes, static fn (self $a, self $b): int => $a->startOffset <=> $b->startOffset);

        return $nodes;
    }

    /**
     * @internal
     */
    public function setSource(
        string $source,
        int $startOffset,
        int $endOffset,
    ): void
    {
        $this->source = $source;
        $this->startOffset = $startOffset;
        $this->endOffset = $endOffset;
    }

}
