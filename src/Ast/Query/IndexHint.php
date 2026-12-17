<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\Node;

/**
 * `{USE | FORCE | IGNORE} {INDEX | KEY} [FOR {JOIN | ORDER BY | GROUP BY}] (index, ...)`
 *
 * @api
 */
final class IndexHint extends Node
{

    /**
     * @param IndexHintScope|null $scope   null when the hint has no FOR clause
     * @param list<string>        $indexes index names, `PRIMARY` for the primary key; only USE accepts an empty list
     */
    public function __construct(
        public readonly IndexHintAction $action,
        public readonly ?IndexHintScope $scope,
        public readonly array $indexes,
    )
    {
    }

    public function getChildren(): array
    {
        return [];
    }

}
