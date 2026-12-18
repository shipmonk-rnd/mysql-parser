<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Statement;

/**
 * `UPDATE HISTOGRAM ON column, ... USING DATA 'json'`: the histogram is given, not computed
 *
 * @api
 */
final class UpdateHistogramUsingData extends HistogramAction
{

    /**
     * @param non-empty-list<string> $columns
     * @param string                 $data    decoded text of the string, a JSON document
     */
    public function __construct(
        array $columns,
        public readonly string $data,
    )
    {
        parent::__construct($columns);
    }

}
