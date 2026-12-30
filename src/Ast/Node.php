<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

use LogicException;
use ShipMonk\MySqlParser\Parser\SourceText;
use ShipMonk\MySqlParser\ParserOptions;
use function array_pop;
use function array_reverse;
use function is_a;
use function substr;
use function usort;

/**
 * @api
 */
abstract class Node
{

    private ?SourceText $source = null;

    private int $startOffset = 0;

    private int $endOffset = 0;

    /**
     * Exact source text of the node, comments included.
     * It is empty for a node that the parser did not create.
     */
    public function getSql(): string
    {
        return $this->source === null ? '' : substr($this->source->text, $this->startOffset, $this->endOffset - $this->startOffset);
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
     * It throws a LogicException when the class is not Node or a subclass of Node, for example when the class does not exist.
     *
     * @param class-string<T> $class node class; an abstract class finds all its subclasses
     * @return list<T>
     *
     * @template T of Node
     *
     * @throws LogicException
     */
    final public function find(string $class): array
    {
        if (!is_a($class, self::class, true)) {
            throw new LogicException("Cannot find {$class}: it is not a node class.");
        }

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
     * The order of the parts stays when they are not from one source text. The texts are compared, not the SourceText objects:
     * the offsets of two parses of the same text have the same meaning.
     *
     * @param T|list<T>|null ...$parts
     * @return list<T>
     *
     * @template T of Node
     */
    final protected static function collectInSourceOrder(self|array|null ...$parts): array
    {
        $nodes = self::collect(...$parts);
        $text = null;
        foreach ($nodes as $node) {
            $nodeText = $node->source->text ?? '';
            $text ??= $nodeText;
            if ($nodeText !== $text) {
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
        SourceText $source,
        int $startOffset,
        int $endOffset,
    ): void
    {
        $this->source = $source;
        $this->startOffset = $startOffset;
        $this->endOffset = $endOffset;
    }

    /**
     * Source text that contains the node, null for a node that the parser did not create
     *
     * @internal
     */
    public function getSourceText(): ?SourceText
    {
        return $this->source;
    }

    /**
     * Options of the parser that created the node, null for a node that the parser did not create
     *
     * @internal
     */
    public function getParserOptions(): ?ParserOptions
    {
        return $this->source?->options;
    }

}
