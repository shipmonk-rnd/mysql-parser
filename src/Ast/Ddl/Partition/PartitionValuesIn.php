<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Partition;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `VALUES IN (value, ...)` or `VALUES IN ((value, value), ...)`
 *
 * @api
 */
final class PartitionValuesIn extends PartitionValues
{

    /**
     * @param non-empty-list<non-empty-list<Expression>> $rows one value for each column in a row; `IN (1, 2)` is two rows with one value
     */
    public function __construct(
        public readonly array $rows,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return self::collect(...$this->rows);
    }

}
