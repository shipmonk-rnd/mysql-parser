<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Partition;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `VALUES LESS THAN (value, ...)` or `VALUES LESS THAN MAXVALUE`
 *
 * @api
 */
final class PartitionValuesLessThan extends PartitionValues
{

    /**
     * @param non-empty-list<Expression> $values one value for each column; MAXVALUE is a MaxValueKeyword, also without parentheses
     */
    public function __construct(
        public readonly array $values,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return $this->values;
    }

}
