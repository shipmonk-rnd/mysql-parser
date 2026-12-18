<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Partition;

use ShipMonk\MySqlParser\Ast\Expression\Expression;

/**
 * `[LINEAR] HASH (expression)`
 *
 * @api
 */
final class HashPartitioning extends PartitioningMethod
{

    public function __construct(
        public readonly Expression $expression,
        public readonly bool $linear,
    )
    {
    }

    /**
     * @return list<Expression>
     */
    public function getChildren(): array
    {
        return [$this->expression];
    }

}
