<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\TableName;

/**
 * `TABLE name`
 *
 * @api
 */
final class ExplicitTable extends QueryBody
{

    public function __construct(
        public readonly TableName $table,
    )
    {
    }

    /**
     * @return list<TableName>
     */
    public function getChildren(): array
    {
        return [$this->table];
    }

}
