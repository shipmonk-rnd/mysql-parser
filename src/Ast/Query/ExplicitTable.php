<?php declare(strict_types = 1);

namespace ShipMonk\MySqlParser\Ast\Query;

use ShipMonk\MySqlParser\Ast\QualifiedName;

/**
 * `TABLE name`
 *
 * @api
 */
final class ExplicitTable extends QueryBody
{

    public function __construct(
        public readonly QualifiedName $table,
    )
    {
    }

    /**
     * @return list<QualifiedName>
     */
    public function getChildren(): array
    {
        return [$this->table];
    }

}
