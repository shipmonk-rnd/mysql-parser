<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast;

use function substr;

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
