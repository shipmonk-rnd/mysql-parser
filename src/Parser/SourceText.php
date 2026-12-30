<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Parser;

use LogicException;
use ShipMonk\MySqlParser\ParserOptions;
use function count;
use function intdiv;

/**
 * Text that one call of the parser reads. All nodes of that call share it.
 *
 * @internal
 */
final class SourceText
{

    /**
     * @param list<array{int, int, int}> $versionComments byte offsets of each version comment that the server reads and that contains a token:
     *                                                    of its start, of its content after the version, and of its end `*\/`
     */
    public function __construct(
        public readonly string $text,
        public readonly ParserOptions $options,
        private readonly array $versionComments,
    )
    {
    }

    /**
     * @return array{int, int, int}|null offsets of the version comment whose content includes the offset
     */
    public function findVersionComment(int $offset): ?array
    {
        $low = 0;
        $high = count($this->versionComments) - 1;
        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            $comment = $this->versionComments[$middle] ?? throw new LogicException('The index is always in the list.');
            if ($offset < $comment[1]) {
                $high = $middle - 1;
            } elseif ($offset > $comment[2]) {
                $low = $middle + 1;
            } else {
                return $comment;
            }
        }

        return null;
    }

}
