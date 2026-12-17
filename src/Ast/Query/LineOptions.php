<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Expression\Literal;
use ShipMonk\MySqlParser\Ast\Node;

/**
 * `LINES [STARTING BY 'text'] [TERMINATED BY 'text']`
 * The server uses the last of repeated options.
 *
 * @api
 */
final class LineOptions extends Node
{

    /**
     * @param Literal|null $startingBy   string, hexadecimal or bit literal
     * @param Literal|null $terminatedBy string, hexadecimal or bit literal
     */
    public function __construct(
        public readonly ?Literal $startingBy,
        public readonly ?Literal $terminatedBy,
    )
    {
    }

    /**
     * @return list<Literal>
     */
    public function getChildren(): array
    {
        return self::collectInSourceOrder($this->startingBy, $this->terminatedBy);
    }

}
