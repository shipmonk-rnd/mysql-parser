<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * What ANALYZE TABLE does with the histograms of columns
 *
 * @api
 */
abstract class HistogramAction extends Node
{

    /**
     * @param non-empty-list<string> $columns
     */
    public function __construct(
        public readonly array $columns,
    )
    {
    }

    /**
     * @return list<Node>
     */
    public function getChildren(): array
    {
        return [];
    }

}
