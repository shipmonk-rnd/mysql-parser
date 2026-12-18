<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Partition;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `RANGE (expression)` or `RANGE COLUMNS (columns)`
 *
 * @api
 */
final class RangePartitioning extends PartitioningMethod
{

    /**
     * @param Expression|non-empty-list<string> $by expression, or column names of the COLUMNS form
     */
    public function __construct(
        public readonly Expression|array $by,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->by instanceof Expression ? [$this->by] : [];
    }

}
