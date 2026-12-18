<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * `UPDATE HISTOGRAM ON column, ... [WITH buckets BUCKETS]`
 *
 * @api
 */
final class UpdateHistogram extends HistogramAction
{

    /**
     * @param non-empty-list<string> $columns
     * @param numeric-string|null    $buckets number of buckets as written, null when not given
     */
    public function __construct(
        array $columns,
        public readonly ?string $buckets,
    )
    {
        parent::__construct($columns);
    }

}
