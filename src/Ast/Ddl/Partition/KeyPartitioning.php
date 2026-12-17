<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Ddl\Partition;

/**
 * `[LINEAR] KEY [ALGORITHM = n] (columns)`
 *
 * @api
 */
final class KeyPartitioning extends PartitioningMethod
{

    /**
     * @param list<string> $columns   empty when the server uses the primary key: `KEY ()`
     * @param string|null  $algorithm number of the ALGORITHM clause, as written
     */
    public function __construct(
        public readonly array $columns,
        public readonly ?string $algorithm,
        public readonly bool $linear,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
